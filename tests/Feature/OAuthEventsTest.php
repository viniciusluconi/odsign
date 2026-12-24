<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\OauthConnection;
use App\Models\Plan;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Billing\UsagePlan;
use App\Services\FeatureManager;
use App\Services\WebhookDispatcher;
use App\Support\OutboundUrl;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesOAuth;
use Tests\TestCase;

/**
 * Eventos do aplicativo e gestão dos aplicativos conectados: a entrega assinada com o segredo do aplicativo, em
 * qualquer plano (D3), o connection.revoked e o account.plan_changed, a aba Aplicativos conectados e a lista do
 * Superadmin. Nunca chama a rede (DNS e HTTP simulados).
 */
class OAuthEventsTest extends TestCase
{
    use UsesOAuth;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        OutboundUrl::$resolver = fn (string $host) => ['93.184.216.34'];
        Http::fake(['app.cliente.test/*' => Http::response('ok', 200), 'hooks.cliente.test/*' => Http::response('ok', 200)]);
        $this->makeClient();
    }

    protected function tearDown(): void
    {
        OutboundUrl::$resolver = null;
        parent::tearDown();
    }

    protected function admin(?Plan $plan = null): User
    {
        $plan ??= Plan::factory()->create(['name' => 'Business']);
        $account = Account::factory()->create(['name' => 'Frutuoso e Luconi', 'plan_id' => $plan->id]);

        return User::factory()->create(['account_id' => $account->id, 'name' => 'Ana Souza', 'phone_verified_at' => now()]);
    }

    protected function basic(): array
    {
        return ['Authorization' => 'Basic '.base64_encode($this->client->client_id.':'.$this->clientSecret), 'Accept' => 'application/json'];
    }

    public function test_app_events_reach_each_connection_signed_with_the_app_secret_even_without_the_webhooks_feature(): void
    {
        $starter = Plan::factory()->create(['name' => 'Starter', 'price' => 0]);
        FeatureOverride::create(['feature_key' => 'webhooks', 'scope' => 'plan', 'scope_id' => $starter->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $user = $this->admin($starter);
        $accountHook = Webhook::create(['account_id' => $user->account_id, 'url' => 'https://hooks.cliente.test/odsign', 'events' => Webhook::EVENTS, 'secret' => 'whsec_conta', 'active' => true]);
        $first = $this->connect($user);
        $second = $this->connect($user);

        $envelope = (new Envelope)->forceFill(['id' => 91, 'account_id' => $user->account_id, 'subject' => 'Contrato de honorários', 'status' => 'completed']);
        app(WebhookDispatcher::class)->envelope($envelope, 'envelope.completed');

        // O webhook da conta segue exigindo a funcionalidade; os eventos do aplicativo, não.
        $this->assertSame(0, $accountHook->deliveries()->count());
        foreach ([$first, $second] as $tokens) {
            $id = $tokens['connection']['id'];
            $delivery = WebhookDelivery::where('oauth_connection_id', $id)->where('event', 'envelope.completed')->sole();
            $this->assertNotNull($delivery->delivered_at);
            Http::assertSent(function (ClientRequest $r) use ($delivery, $id, $user) {
                $body = json_decode($r->body(), true);

                return $r->url() === 'https://app.cliente.test/api/v1/webhooks/odsign'
                    && $r->header('X-Signature')[0] === hash_hmac('sha256', $r->body(), (string) $this->eventsSecret)
                    && $r->header('X-Event')[0] === 'envelope.completed'
                    && $r->header('X-Delivery')[0] === (string) $delivery->id
                    && ctype_digit($r->header('X-Timestamp')[0])
                    && $body['connection'] === ['id' => $id, 'account_id' => $user->account_id]
                    && $body['envelope']['id'] === 91 && $body['envelope']['subject'] === 'Contrato de honorários';
            });
        }

        // Aplicativo desativado pela equipe: nada mais sai.
        $this->client->update(['active' => false]);
        app(WebhookDispatcher::class)->envelope($envelope, 'envelope.voided');
        $this->assertSame(0, WebhookDelivery::where('event', 'envelope.voided')->count());
    }

    public function test_connection_revoked_goes_to_the_app_when_an_admin_disconnects_and_not_when_the_app_does(): void
    {
        $user = $this->admin();
        $tokens = $this->connect($user);
        $id = $tokens['connection']['id'];
        $this->actingAs($user)->get(route('settings.api', ['tab' => 'aplicativos']))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Settings/Api')->where('tab', 'aplicativos')->has('connections', 1)
                ->where('connections.0.app.name', 'Aplicativo Exemplo')->where('connections.0.connected_by', 'Ana Souza')->has('connections.0.scopes', 4));

        $this->delete(route('settings.connections.destroy', $id))->assertRedirect(route('settings.api', ['tab' => 'aplicativos']))->assertSessionHas('success');
        $connection = OauthConnection::find($id);
        $this->assertSame(['admin', $user->id], [$connection->revoke_reason, $connection->revoked_by]);
        $this->getJson('/api/v1/account', $this->bearer($tokens['access_token']))->assertUnauthorized();
        $revoked = WebhookDelivery::where('event', 'connection.revoked')->sole();
        $this->assertSame(['id' => $id, 'account_id' => $user->account_id], $revoked->payload['connection']);
        $this->assertSame('admin', $revoked->payload['reason']);
        $this->assertNotNull($revoked->delivered_at, 'o aviso sai mesmo com a conexão já desfeita');
        $this->assertSame(1, ActivityLog::where('action', 'oauth_disconnected')->where('user_id', $user->id)->count());

        // Depois de desfeita, a conexão não recebe mais eventos de envelope.
        app(WebhookDispatcher::class)->envelope((new Envelope)->forceFill(['id' => 92, 'account_id' => $user->account_id, 'subject' => 'X', 'status' => 'sent']), 'envelope.sent');
        $this->assertSame(0, WebhookDelivery::where('event', 'envelope.sent')->count());

        // O próprio aplicativo desconectou: ele já sabe, sem connection.revoked.
        $other = $this->connect($user);
        $this->post(route('oauth.revoke'), ['token' => $other['refresh_token']], $this->basic())->assertOk();
        $this->assertSame(1, WebhookDelivery::where('event', 'connection.revoked')->count());
        $this->actingAs($user)->get(route('settings.api', ['tab' => 'aplicativos']))->assertInertia(fn ($p) => $p->has('connections', 0));
    }

    public function test_plan_limit_and_status_changes_reach_the_connected_apps(): void
    {
        $user = $this->admin();
        $this->connect($user);
        $corporate = Plan::factory()->create(['name' => 'Corporate']);
        $user->account->update(['plan_id' => $corporate->id]);
        $event = WebhookDelivery::where('event', 'account.plan_changed')->sole();
        $this->assertSame(['id' => $user->account_id, 'plan' => 'Corporate', 'status' => 'active'], $event->payload['account']);
        $this->assertNotNull($event->delivered_at);

        // Mudança que não é de plano, limite ou situação: nada sai.
        $user->account->update(['name' => 'Outro nome']);
        $user->account->update(['custom_limits' => ['max_envelopes_month' => 10]]);
        $this->assertSame(2, WebhookDelivery::where('event', 'account.plan_changed')->count());
        // O excedente fica nas configurações da conta, e o limite do mês muda com ele.
        app(UsagePlan::class)->overage($user->account->fresh(), false, $user);
        $this->assertSame(3, WebhookDelivery::where('event', 'account.plan_changed')->count());
        $user->account->update(['status' => 'suspended']);
        $this->assertSame('suspended', WebhookDelivery::where('event', 'account.plan_changed')->latest('id')->first()->payload['account']['status']);
    }

    public function test_connected_apps_are_managed_only_by_admins_of_the_same_account(): void
    {
        $user = $this->admin();
        $tokens = $this->connect($user);
        $sender = User::factory()->create(['account_id' => $user->account_id, 'role' => 'sender', 'phone_verified_at' => now()]);
        $this->actingAs($sender)->get(route('settings.api', ['tab' => 'aplicativos']))->assertForbidden();
        $this->actingAs($sender)->delete(route('settings.connections.destroy', $tokens['connection']['id']))->assertForbidden();
        $this->actingAs($this->admin())->delete(route('settings.connections.destroy', $tokens['connection']['id']))->assertNotFound();
        $this->assertNull(OauthConnection::withoutGlobalScopes()->sole()->revoked_at);
    }

    public function test_superadmin_lists_and_toggles_the_oauth_clients(): void
    {
        $user = $this->admin();
        $this->connect($user);
        $sa = User::factory()->superadmin()->create(['account_id' => null]);
        $this->actingAs($sa)->get(route('superadmin.integrations.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Superadmin/Integrations')->has('oauthClients', 1)
                ->where('oauthClients.0.name', 'Aplicativo Exemplo')->where('oauthClients.0.client_id', $this->client->client_id)
                ->where('oauthClients.0.active_connections', 1)->where('oauthClients.0.events_url', 'https://app.cliente.test/api/v1/webhooks/odsign')
                ->missing('oauthClients.0.secret_hash'));
        $this->post(route('superadmin.integrations.oauth.toggle', $this->client->id))->assertRedirect()->assertSessionHas('success');
        $this->assertFalse($this->client->fresh()->active);
    }
}

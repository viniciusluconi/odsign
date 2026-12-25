<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Folder;
use App\Models\IdentityDocument;
use App\Models\OauthClient;
use App\Models\OauthConnection;
use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Models\ShortUrl;
use App\Models\UsageInvoice;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Tenant;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\MakesShortLinks;
use Tests\TestCase;

/**
 * Varredura de contas (multi-tenant): toda rota web logada que recebe um registro (envelope, modelo, contato, pasta,
 * envio em massa, webhook, token, aplicativo conectado, usuário, documento, destinatário, documento pessoal, documento
 * enviado e link curto) responde 404 ou 403 quando o registro é de outra conta, inclusive com o envelope da própria conta e o
 * registro filho da outra. Rota nova com registro na URL entra aqui sozinha; parâmetro novo faz o teste falhar até ser
 * incluído em records(). E quem não tem conta (Superadmin da plataforma) não acha nada de conta nenhuma em tela alguma.
 */
class TenantIsolationTest extends TestCase
{
    use MakesShortLinks;

    /**
     * Fora da varredura: assinatura por token (pública), API e app do iPhone (token próprio), Superadmin, a contratação e
     * o descadastro dos avisos por e-mail (link público assinado, sem login: a assinatura da URL é que protege o usuário).
     */
    protected const SKIP_PREFIXES = ['superadmin.', 'signing.', 'api.', 'mobile.', 'checkout.', 'short.', 'site.', 'docs.', 'email.unsubscribe'];

    public function test_every_route_with_another_accounts_record_is_refused(): void
    {
        // Sem os limites de pedidos por minuto: a varredura faz uma centena deles, e um 429 esconderia a resposta.
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
        $this->linksOn(); // desligados, a página deles é 404 para todos
        $other = $this->records(User::factory()->create());
        $mine = $this->records(User::factory()->create());
        $this->actingAs($mine['_admin']);
        // Controle: com os registros da própria conta, as mesmas telas abrem (o 404 abaixo é da conta, não do login).
        $this->get(route('envelopes.show', $mine['envelope']))->assertOk();
        $this->get(route('batches.show', $mine['batch']))->assertOk();
        $this->get(route('documents.show', ['envelope' => $mine['envelope'], 'document' => $mine['document']]))->assertOk();
        $this->put(route('links.update', $mine['link']), ['url' => 'https://exemplo.com.br/meu'])->assertSessionHasNoErrors()->assertRedirect();

        $checked = [];
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! $this->bindsRecords($route) || Str::startsWith($name, self::SKIP_PREFIXES) || $name === '') {
                continue;
            }
            $params = [];
            foreach ($route->parameterNames() as $param) {
                if (! array_key_exists($param, $other)) {
                    $missing[] = "{$name} ({$param})";

                    continue 2;
                }
                $params[$param] = $other[$param];
            }
            $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();

            // 1) Tudo da outra conta.
            $status = $this->call($method, route($name, $params), [], [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
            $this->assertContains($status, [403, 404], "{$method} {$route->uri()} ({$name}) respondeu {$status} com o registro de outra conta");
            $checked[] = $name;

            // 2) O envelope da própria conta com o registro filho da outra.
            if (array_key_exists('envelope', $params) && count($params) > 1 && ! array_key_exists('kind', $params)) {
                $status = $this->call($method, route($name, ['envelope' => $mine['envelope']] + $params), [], [], [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode();
                $this->assertContains($status, [403, 404], "{$method} {$route->uri()} ({$name}) respondeu {$status} com o envelope da conta e o registro filho de outra");
            }
        }

        $this->assertSame([], $missing, 'Rota nova com registro na URL: inclua o parâmetro em records()');
        $this->assertGreaterThan(40, count($checked), 'a varredura passou pelas rotas');
        // E nada mudou na outra conta.
        Tenant::clear();
        $this->assertNotNull(Envelope::withoutGlobalScopes()->find($other['envelope'])?->subject);
        $this->assertSame('active', User::find($other['user'])->status);
        $this->assertSame('https://exemplo.com.br/', ShortUrl::find($other['link'])?->url);
    }

    public function test_who_has_no_account_finds_nothing_of_any_account(): void
    {
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
        $this->linksOn(); // desligados, a página deles é 404 para todos
        $owner = User::factory()->create(['email' => 'dono@conta.test']);
        $other = $this->records($owner);
        $team = User::factory()->superadmin()->create(['account_id' => null, 'email' => 'equipe@plataforma.test']);
        $colleague = User::factory()->superadmin()->create(['account_id' => null, 'email' => 'colega@plataforma.test']);
        // O envelope da conta espera a assinatura de quem não tem conta: ela abre pelo link do convite, não pelas telas.
        Envelope::withoutGlobalScopes()->whereKey($other['envelope'])->update(['status' => 'sent', 'sent_at' => now()]);
        Recipient::whereKey($other['recipient'])->update(['status' => 'sent', 'email' => $team->email]);
        $secrets = ['Contrato da conta '.$owner->account_id, 'Contato '.$owner->id, 'Pasta '.$owner->id, 'link-da-conta-'.$owner->id, $owner->email, $colleague->email];

        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! in_array('auth', $route->gatherMiddleware(), true) || Str::startsWith($name, ['superadmin.', 'dev.', 'logout'])) {
                continue;
            }
            $records = $this->bindsRecords($route);
            // Os usuários sem conta também não se administram entre si em Configurações › Usuários.
            $params = collect($route->parameterNames())->mapWithKeys(fn ($p) => [$p => $p === 'user' ? $colleague->id : $other[$p]])->all();
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if ($name === 'avatar.show' || (! $records && $method !== 'GET')) {
                    continue; // a foto dos usuários aparece no Superadmin
                }
                $response = $this->actingAs($team->fresh())->call($method, route($name, $params), ['q' => 'conta', 'date' => 'all'], [], [], ['HTTP_ACCEPT' => 'application/json']);
                $label = "{$method} {$route->uri()} ({$name})";
                if ($records) {
                    $this->assertContains($response->getStatusCode(), [403, 404], $label);
                }
                $this->assertLessThan(500, $response->getStatusCode(), $label);
                $content = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
                foreach ($secrets as $secret) {
                    $this->assertStringNotContainsString($secret, $content, $label);
                }
                $checked++;
            }
        }
        $this->assertGreaterThan(70, $checked, 'a varredura passou pelas rotas');

        foreach (['links.index', 'envelopes.index', 'envelopes.export', 'reports.index', 'reports.export', 'settings.users', 'settings.account'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
        $this->post(route('envelopes.store'))->assertForbidden();
        $this->post(route('folders.store'), ['name' => 'Sem conta'])->assertForbidden();
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('tasks', [])->where('overview.completed', 0));
        $this->getJson(route('search', ['q' => 'Contrato']))->assertExactJson(['envelopes' => [], 'templates' => [], 'contacts' => []]);

        $this->assertSame('sent', Envelope::withoutGlobalScopes()->find($other['envelope'])->status);
        $this->assertModelExists($colleague);
    }

    /** A rota recebe algum registro do banco (route model binding)? */
    protected function bindsRecords(RoutingRoute $route): bool
    {
        return $route->signatureParameters(['subClass' => UrlRoutable::class]) !== [];
    }

    /**
     * Um registro de cada tipo na conta do administrador, pelas telas quando dá (envelope com documento e destinatário,
     * modelo) e direto no banco no resto. Devolve [parâmetro da rota => id].
     *
     * @return array<string, mixed>
     */
    protected function records(User $admin): array
    {
        $this->actingAs($admin)->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::latest('id')->first();
        $this->postJson(route('documents.store', $envelope), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $envelope), [
            'subject' => 'Contrato da conta '.$admin->account_id,
            'recipients' => [['type' => 'signer', 'name' => 'Signatário', 'email' => "assina{$admin->id}@teste.test", 'routing_order' => 1]],
        ])->assertSessionHasNoErrors();
        $envelope->refresh()->load(['documents', 'recipients']);
        $recipient = $envelope->recipients->first();

        $this->post(route('templates.store'))->assertRedirect();
        $template = Envelope::templates()->latest('id')->first();

        Tenant::set($admin->account_id);
        $batch = EnvelopeBatch::create(['user_id' => $admin->id, 'name' => 'Lote', 'status' => 'processing', 'total' => 1]);
        Tenant::clear();
        $client = OauthClient::register(['name' => 'Aplicativo '.$admin->id, 'redirect_uris' => ['https://app.cliente.test/cb'], 'scopes' => ['account:read']])[0];
        $identity = IdentityDocument::create(['envelope_id' => $envelope->id, 'recipient_id' => $recipient->id, 'side' => 'front', 'document_type' => 'cnh', 'path' => 'identity/x.bin', 'sha256' => str_repeat('a', 64), 'width' => 40, 'height' => 25, 'bytes' => 10]);
        $attachment = RecipientAttachment::create(['recipient_id' => $recipient->id, 'envelope_id' => $envelope->id, 'request_id' => 'rg', 'path' => 'attachments/x.bin', 'name' => 'rg.pdf', 'mime' => 'application/pdf', 'size' => 10, 'sha256' => str_repeat('b', 64)]);

        return [
            '_admin' => $admin,
            'envelope' => $envelope->id,
            'template' => $template->id,
            'document' => $envelope->documents->first()->id,
            'recipient' => $recipient->id,
            'identityDocument' => $identity->id,
            'attachment' => $attachment->id,
            'kind' => 'original',
            'batch' => $batch->id,
            'contact' => Contact::create(['account_id' => $admin->account_id, 'user_id' => $admin->id, 'name' => 'Contato '.$admin->id])->id,
            'folder' => Folder::create(['account_id' => $admin->account_id, 'user_id' => $admin->id, 'name' => 'Pasta '.$admin->id])->id,
            'webhook' => Webhook::create(['account_id' => $admin->account_id, 'url' => 'https://cliente.test/hook'.$admin->id, 'events' => Webhook::EVENTS, 'secret' => 'x', 'active' => true])->id,
            'apiToken' => ApiToken::create(['user_id' => $admin->id, 'name' => 'Token', 'kind' => 'personal', 'token_hash' => hash('sha256', Str::random(40))])->id,
            'oauthConnection' => OauthConnection::create(['oauth_client_id' => $client->id, 'account_id' => $admin->account_id, 'user_id' => $admin->id, 'scopes' => ['account:read']])->id,
            'user' => User::factory()->create(['account_id' => $admin->account_id, 'role' => 'sender'])->id,
            'link' => ShortUrl::create(['account_id' => $admin->account_id, 'user_id' => $admin->id, 'code' => 'link-da-conta-'.$admin->id, 'custom' => true, 'url' => 'https://exemplo.com.br/'])->id,
            'invoice' => UsageInvoice::create(['account_id' => $admin->account_id, 'kind' => 'usage', 'month' => '2026-12-01', 'envelopes' => 9, 'free' => 0, 'lines' => [], 'amount' => 17.91, 'carried' => 0, 'total' => 17.91, 'status' => 'open', 'result' => 'declined', 'closed_at' => now()])->id,
        ];
    }
}

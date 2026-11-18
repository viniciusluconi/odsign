<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\MarketingConversion;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Marketing\ConversionTracker;
use App\Support\SignupOrigin;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Envio das conversões às plataformas de anúncio (docs/modulos/medicao-e-atribuicao.md): nada sai com as integrações
 * desligadas; Google e Microsoft pelo arquivo protegido; Meta pela Conversions API, com e-mail e celular em SHA-256, o fbc
 * e o event_id; a oposição da conta e a falha de uma plataforma nunca atrapalham o fluxo.
 */
class MarketingConversionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 15:00:00');
        Http::preventStrayRequests();
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, '1');
    }

    /** Conta vinda de um anúncio, com o administrador e o cadastro (IP e navegador). */
    protected function account(array $click, array $utm = ['source' => 'google'], ?string $email = null): Account
    {
        static $n = 0;
        $email ??= 'dona'.(++$n).'@escritorio.test';
        $account = Account::factory()->create(['settings' => ['signup' => ['at' => now()->toIso8601String(), 'origin' => ['utm' => $utm, 'click' => $click, 'lp' => 'odsign.com.br/solucoes/contabilidade', 'ts' => '2026-11-18T14:00:00Z']]]]);
        $user = User::factory()->create(['account_id' => $account->id, 'role' => 'admin', 'email' => $email, 'phone' => '55119876'.str_pad((string) $n, 5, '0', STR_PAD_LEFT)]);
        Signup::create(['email' => mb_strtolower($email), 'user_id' => $user->id, 'ip' => '200.100.50.25', 'user_agent' => 'Mozilla/5.0 Teste', 'completed_at' => now()]);

        return $account;
    }

    protected function integration(string $type, array $credentials): void
    {
        Integration::create(['type' => $type, 'active' => true, 'credentials' => $credentials]);
    }

    public function test_nothing_goes_out_while_the_integrations_are_off(): void
    {
        $account = $this->account(['gclid' => 'CLIQUE1', 'fbclid' => 'FB1']);
        app(ConversionTracker::class)->record($account, 'cadastro');
        app(ConversionTracker::class)->record($account, 'pagamento_1', 'primeiro', 2900);
        $this->assertSame(0, MarketingConversion::count());
        Http::assertNothingSent();
        $this->get('/conversoes/google.csv')->assertUnauthorized();
    }

    public function test_google_feed_lists_only_clicks_with_gclid_inside_90_days_behind_a_password(): void
    {
        $this->integration('google_ads', ['feed_password' => 'senha-do-arquivo', 'name_cadastro' => 'ODSign - Cadastro', 'name_pagamento_1' => 'ODSign - Pagamento']);
        $tracker = app(ConversionTracker::class);
        $paid = $this->account(['gclid' => 'CLIQUE1']);
        $tracker->record($paid, 'cadastro');
        $tracker->record($paid, 'pagamento_1', 'primeiro', 2990);
        $tracker->record($paid, 'ativacao', 'primeiro'); // sem nome configurado: não vai
        $organic = $this->account([]);
        $tracker->record($organic, 'cadastro');
        $old = $this->account(['gclid' => 'ANTIGO']);
        $settings = $old->settings;
        $settings['signup']['origin']['ts'] = '2026-07-01T10:00:00Z';
        $old->update(['settings' => $settings]);
        $tracker->record($old->fresh(), 'pagamento_1', 'primeiro', 2990); // mais de 90 dias depois do clique
        $this->assertSame(2, MarketingConversion::where('destination', 'google')->count());

        $this->get('/conversoes/google.csv')->assertUnauthorized();
        $this->get('/conversoes/google.csv', ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'errada'])->assertUnauthorized();
        $csv = $this->call('GET', '/conversoes/google.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'senha-do-arquivo'])->assertOk()->getContent();
        $this->assertSame([
            'Parameters:TimeZone=America/Sao_Paulo',
            '"Google Click ID","Conversion Name","Conversion Time","Conversion Value","Conversion Currency"',
            'CLIQUE1,"ODSign - Cadastro","2026-11-18 12:00:00",,',
            'CLIQUE1,"ODSign - Pagamento","2026-11-18 12:00:00",29.90,BRL',
        ], array_values(array_filter(explode("\n", $csv))));
        $this->assertSame(2, MarketingConversion::where('destination', 'google')->where('status', 'exported')->count());
    }

    public function test_microsoft_feed_uses_msclkid_and_its_own_columns(): void
    {
        $this->integration('microsoft_ads', ['feed_password' => 'segredo-ms', 'name_pagamento_1' => 'Pagamento']);
        $account = $this->account(['msclkid' => 'MS123'], ['source' => 'bing']);
        app(ConversionTracker::class)->record($account, 'pagamento_1', 'primeiro', 14900);
        $csv = $this->call('GET', '/conversoes/microsoft.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'segredo-ms'])->assertOk()->getContent();
        $this->assertStringStartsWith("Parameters:TimeZone=-0300\n\"Microsoft Click Id\",\"Conversion Name\",\"Conversion Time\",\"Conversion Value\",\"Conversion Currency Code\"\nMS123,Pagamento,", $csv);
        $this->assertStringContainsString(',149.00,BRL', $csv);
    }

    public function test_meta_receives_hashed_contact_fbc_and_the_outbox_id_as_event_id(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'ABC'])]);
        $this->integration('meta_ads', ['dataset_id' => '123456789', 'access_token' => 'TOKEN-SECRETO', 'api_version' => 'v27.0', 'only_meta' => true]);
        $account = $this->account(['fbclid' => 'FBCLID9'], ['source' => 'instagram'], 'Dona@Escritorio.test');
        User::where('account_id', $account->id)->update(['phone' => '5511987654321']);
        app(ConversionTracker::class)->record($account, 'pagamento_1', 'primeiro', 2900);

        $conversion = MarketingConversion::where('destination', 'meta')->sole();
        $this->assertSame('sent', $conversion->status);
        Http::assertSent(function (HttpRequest $r) use ($conversion) {
            $event = json_decode($r['data'], true)[0];

            return str_contains($r->url(), '/v27.0/123456789/events') && $r['access_token'] === 'TOKEN-SECRETO'
                && $event['event_name'] === 'Purchase' && $event['event_id'] === (string) $conversion->id && $event['action_source'] === 'website'
                && $event['user_data']['em'] === [hash('sha256', 'dona@escritorio.test')] && $event['user_data']['ph'] === [hash('sha256', '5511987654321')]
                && $event['user_data']['fbc'] === 'fb.1.'.(strtotime('2026-11-18T14:00:00Z') * 1000).'.FBCLID9'
                && $event['user_data']['client_ip_address'] === '200.100.50.25' && $event['custom_data'] === ['currency' => 'BRL', 'value' => 29]
                && $event['event_source_url'] === 'https://odsign.com.br/solucoes/contabilidade';
        });
        $this->assertStringNotContainsString('TOKEN-SECRETO', (string) $conversion->last_response);

        // Só quem veio da Meta: a conta do Google não vai.
        app(ConversionTracker::class)->record($this->account(['gclid' => 'G1']), 'cadastro');
        $this->assertSame(1, MarketingConversion::where('destination', 'meta')->count());
    }

    public function test_opposition_and_platform_failures_never_block_the_flow(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token']], 400)]);
        $this->integration('meta_ads', ['dataset_id' => '123456789', 'access_token' => 'TOKEN', 'only_meta' => false]);

        // A Meta recusa: o pagamento é baixado do mesmo jeito e a linha guarda o motivo, sem o token.
        $account = $this->account(['fbclid' => 'FB2']);
        $plan = Plan::factory()->create(['price' => 29]);
        $sub = Subscription::create(['account_id' => $account->id, 'plan_id' => $plan->id, 'status' => 'active', 'value' => 29, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'PIX']);
        $payment = Payment::create(['account_id' => $account->id, 'subscription_id' => $sub->id, 'value' => 29, 'due_date' => '2026-11-18', 'status' => 'pending', 'description' => 'Plano']);
        app(BillingService::class)->markPaid($payment);
        $this->assertSame('received', $payment->fresh()->status);
        $failed = MarketingConversion::where('destination', 'meta')->sole();
        $this->assertNotSame('sent', $failed->status);
        $this->assertStringContainsString('Invalid token', (string) $failed->last_response);

        // Oposição de alguém da conta: a linha nasce "skipped" e nada sai.
        Http::fake();
        $opposed = $this->account(['fbclid' => 'FB3']);
        User::where('account_id', $opposed->id)->update(['ad_tracking_opt_out_at' => now()]);
        app(ConversionTracker::class)->record($opposed, 'cadastro');
        $this->assertSame('skipped', MarketingConversion::whereHas('event', fn ($q) => $q->where('account_id', $opposed->id))->sole()->status);
    }

    public function test_profile_shows_the_ad_measurement_switch_only_when_a_platform_is_on(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('communications.ads', null));
        $this->integration('meta_ads', ['dataset_id' => '1', 'access_token' => 'x']);
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('communications.ads', true));

        $this->put(route('settings.communications.update'), ['whatsapp' => true, 'email' => false, 'ads' => false])->assertSessionHas('success');
        $this->assertNotNull($user->fresh()->ad_tracking_opt_out_at);
        $this->assertTrue(ActivityLog::where('action', 'ad_tracking_changed')->exists());
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('communications.ads', false));
    }

    public function test_superadmin_configures_destinations_and_click_ids(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'google_ads'), ['active' => true, 'credentials' => ['name_pagamento_1' => 'ODSign - Pagamento']])->assertSessionHasNoErrors();
        $password = Integration::where('type', 'google_ads')->sole()->credentials['feed_password'];
        $this->assertSame(40, strlen($password), 'senha do arquivo gerada ao salvar');
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('conversionFeeds.user', 'odsign')
            ->where('integrations.google_ads.credentials.feed_password', '••••'.substr($password, -4)));
        $this->post(route('superadmin.integrations.test', 'google_ads'))->assertSessionHas('success');

        $this->put(route('superadmin.origin.click-ids'), ['enabled' => false])->assertSessionHas('success');
        $this->assertFalse(SignupOrigin::clickIdsEnabled());
        $this->get(route('superadmin.origin.index'))->assertInertia(fn ($p) => $p->where('conversions.click_ids', false)->where('conversions.destinations.0.enabled', true));
        $this->get(route('superadmin.origin.feed', 'google'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }
}

<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\MarketingEvent;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\FeatureManager;
use App\Services\Marketing\ConversionTracker;
use App\Services\Marketing\OriginReport;
use App\Support\SignupOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesAuthDomain;
use Tests\TestCase;

/**
 * Medição interna da origem (docs/modulos/medicao-e-atribuicao.md): a origem completa pela URL, sem cookie, até a conta
 * (o aceite da seção 4: gclid, utm_source, lp, src e ts); as somas de visitas e cliques do site; os marcos do funil uma
 * vez por conta; e o relatório Origem no Superadmin.
 */
class MarketingMeasurementTest extends TestCase
{
    use UsesAuthDomain;

    protected const TS = '2026-11-18T14:03:00Z';

    protected const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 14:05:00');
    }

    protected function site(string $path = '/'): string
    {
        return 'http://'.config('site.domain').$path;
    }

    public function test_ad_click_reaches_the_account_with_gclid_campaign_landing_page_referrer_and_arrival(): void
    {
        $this->signupReady();
        // Gravação dos identificadores de clique ligada (desligada por padrão até a Política de privacidade 2.11).
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, '1');
        // A pessoa clica no anúncio: odsign.com.br/?gclid=TESTE&utm_source=google, vinda do Google.
        $this->get($this->site('/?gclid=TESTE&utm_source=google'), ['Referer' => 'https://www.google.com/', 'User-Agent' => self::BROWSER])->assertOk();
        $entry = DB::table('site_metrics')->where('kind', 'entry')->sole();
        $this->assertSame(['odsign.com.br', '/', 'google', 'google', 'www.google.com', 1], [$entry->host, $entry->path, $entry->source, $entry->click, $entry->referrer, $entry->count]);

        // "Comece grátis": o campaign.ts já acrescentou a página de entrada, o domínio de referência e o momento.
        $query = ['gclid' => 'TESTE', 'utm_source' => 'google', 'lp' => 'odsign.com.br', 'src' => 'www.google.com', 'ts' => self::TS];
        $app = $this->get($this->site('/cadastro?'.http_build_query($query)), ['User-Agent' => self::BROWSER])->assertRedirect()->headers->get('Location');
        $secure = $this->get($app)->assertRedirect()->headers->get('Location');
        $this->get($secure)->assertOk();
        $this->inertiaPost(route('signup.start'), ['email' => 'anuncio@empresa.test']);
        $this->assertSame(1, (int) DB::table('site_metrics')->where('kind', 'signup')->where('click', 'google')->sum('count'), 'cadastro iniciado no funil');
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Ana', 'last_name' => 'Anúncio', 'company' => 'Escritório Contábil', 'phone' => '(11) 98765-4331', 'password' => '123456']);
        $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()])->assertStatus(409);

        $account = User::where('email', 'anuncio@empresa.test')->sole()->account;
        $origin = $account->settings['signup']['origin'];
        $this->assertSame('TESTE', $origin['click']['gclid']);
        $this->assertSame('google', $origin['utm']['source']);
        $this->assertSame(['odsign.com.br', 'www.google.com', self::TS], [$origin['lp'], $origin['src'], $origin['ts']]);
        $this->assertSame(['cadastro'], MarketingEvent::where('account_id', $account->id)->pluck('event')->all());
    }

    public function test_click_ids_are_not_stored_until_the_superadmin_turns_them_on(): void
    {
        $request = Request::create('/cadastro', 'GET', ['gclid' => 'TESTE', 'utm_source' => 'google']);
        $this->assertSame('TESTE', SignupOrigin::query($request)['gclid'], 'segue na URL');
        $this->assertArrayNotHasKey('click', SignupOrigin::fromRequest($request), 'mas não é guardado');
        $this->assertArrayNotHasKey('click', SignupOrigin::normalize(['utm' => ['source' => 'google'], 'click' => ['gclid' => 'TESTE']]));
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, '1');
        $this->assertSame(['gclid' => 'TESTE'], SignupOrigin::fromRequest($request)['click']);
    }

    public function test_visits_skip_bots_errors_and_internal_navigation_without_storing_who_visited(): void
    {
        $this->get($this->site('/planos?utm_source=instagram&utm_medium=bio'), ['User-Agent' => self::BROWSER])->assertOk();
        $this->get($this->site('/planos'), ['User-Agent' => self::BROWSER, 'Referer' => 'https://odsign.com.br/'])->assertOk();
        $this->get($this->site('/planos'), ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->assertOk();
        $this->get($this->site('/planos'), ['User-Agent' => self::BROWSER, 'Sec-Purpose' => 'prefetch'])->assertOk();
        $this->get($this->site('/nao-existe'), ['User-Agent' => self::BROWSER])->assertNotFound();
        $this->get($this->site('/sitemap.xml'), ['User-Agent' => self::BROWSER])->assertOk();

        $this->assertSame(2, (int) DB::table('site_metrics')->where('kind', 'view')->sum('count'), 'robô, pré-carregamento, 404 e XML não contam');
        $this->assertSame(1, (int) DB::table('site_metrics')->where('kind', 'entry')->sum('count'), 'a navegação interna é vista, não entrada');
        $this->assertSame(['instagram', 'bio'], [DB::table('site_metrics')->where('kind', 'entry')->value('source'), DB::table('site_metrics')->where('kind', 'entry')->value('medium')]);
        $columns = DB::getSchemaBuilder()->getColumnListing('site_metrics');
        $this->assertEmpty(array_intersect($columns, ['ip', 'user_agent', 'user_id', 'session', 'email']));
    }

    public function test_cta_clicks_are_summed_only_from_the_site(): void
    {
        $send = fn (array $headers, array $body) => $this->call('POST', $this->site('/medicao/clique'), $body, [], [], collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all());
        $body = ['p' => 'https://odsign.com.br/planos', 'b' => 'contratar-12', 'q' => '?utm_source=google&utm_campaign=contadores&gclid=ABC'];
        $send(['Origin' => 'https://odsign.com.br', 'User-Agent' => self::BROWSER], $body)->assertNoContent();
        $send(['Origin' => 'https://odsign.com.br', 'User-Agent' => self::BROWSER], $body)->assertNoContent();
        $send(['Origin' => 'https://outro.test', 'User-Agent' => self::BROWSER], $body)->assertNoContent();
        $send(['User-Agent' => self::BROWSER], $body)->assertNoContent();
        $send(['Origin' => 'https://odsign.com.br', 'User-Agent' => self::BROWSER], ['b' => '<script>'] + $body)->assertNoContent();

        $click = DB::table('site_metrics')->where('kind', 'click')->sole();
        $this->assertSame(['/planos', 'contratar-12', 'google', 'contadores', 'google', 2], [$click->path, $click->label, $click->source, $click->campaign, $click->click, $click->count]);
    }

    public function test_funnel_events_are_recorded_once_and_skip_operation_accounts_and_impersonation(): void
    {
        $admin = User::factory()->create(['email' => 'dona@escritorio.test']);
        $account = $admin->account;
        $tracker = app(ConversionTracker::class);

        $this->assertNotNull($tracker->record($account, 'ativacao', 'primeiro'));
        $this->assertNull($tracker->record($account, 'ativacao', 'primeiro'), 'uma vez por conta, evento e referência');
        $this->assertNull($tracker->record($account, 'inventado'));

        $operation = User::factory()->superadmin()->create();
        $this->assertNull($tracker->record($operation->account ?? Account::factory()->create(), 'cadastro'), 'conta sem Superadmin pode valer');
        $ops = Account::factory()->create();
        User::factory()->superadmin()->create(['account_id' => $ops->id]);
        $this->assertNull($tracker->record($ops, 'cadastro'), 'conta da operação');
        $internal = Account::factory()->create(['plan_id' => Plan::factory()->create(['name' => 'Interno', 'price' => 0])->id]);
        $this->assertNull($tracker->record($internal, 'cadastro'), 'plano Interno');
        $review = Account::factory()->create(['settings' => ['app_review' => true]]);
        $this->assertNull($tracker->record($review, 'cadastro'), 'conta da revisão da Apple');

        $this->withSession(['impersonator_id' => $operation->id])->get('/');
        session(['impersonator_id' => $operation->id]);
        $this->assertNull($tracker->record($account, 'conclusao_1', 'primeiro'), 'nada no "acessar como"');
        session()->forget('impersonator_id');
    }

    public function test_sending_to_someone_else_activates_once_and_correction_or_self_do_not(): void
    {
        $sender = User::factory()->create(['email' => 'rita@escritorio.test']);
        $this->actingAs($sender);
        $send = function (array $recipient) {
            $this->post(route('envelopes.store'))->assertRedirect();
            $env = Envelope::latest('id')->first();
            $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
            $this->put(route('envelopes.update', $env), ['subject' => 'Contrato', 'send' => true, 'recipients' => [$recipient + ['type' => 'signer', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link']]])->assertSessionHasNoErrors();
        };
        $send(['name' => 'Rita', 'email' => 'rita@escritorio.test']);
        $this->assertSame(0, MarketingEvent::where('event', 'ativacao')->count(), 'envio só para si não ativa');
        $send(['name' => 'Cliente', 'email' => 'cliente@empresa.test']);
        $send(['name' => 'Outro', 'email' => 'outro@empresa.test']);
        $this->assertSame(1, MarketingEvent::where('event', 'ativacao')->where('account_id', $sender->account_id)->count());
    }

    public function test_first_payment_renewal_and_refund_carry_the_value(): void
    {
        $account = Account::factory()->create();
        $plan = Plan::factory()->create(['price' => 29.9]);
        $sub = Subscription::create(['account_id' => $account->id, 'plan_id' => $plan->id, 'status' => 'active', 'value' => 29.9, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'PIX']);
        $billing = app(BillingService::class);
        $first = Payment::create(['account_id' => $account->id, 'subscription_id' => $sub->id, 'value' => 29.9, 'due_date' => '2026-11-18', 'status' => 'pending', 'description' => 'Plano']);
        $billing->markPaid($first);
        $second = Payment::create(['account_id' => $account->id, 'subscription_id' => $sub->id, 'value' => 29.9, 'due_date' => '2026-12-18', 'status' => 'pending', 'description' => 'Plano']);
        $billing->markPaid($second);
        $oneOff = Payment::create(['account_id' => $account->id, 'value' => 50, 'due_date' => '2026-12-20', 'status' => 'pending', 'description' => 'Avulsa']);
        $billing->markPaid($oneOff);

        $events = MarketingEvent::where('account_id', $account->id)->orderBy('id')->get();
        $this->assertSame([['pagamento_1', 'primeiro', 2990], ['renovacao', 'pay:'.$second->id, 2990]], $events->map(fn ($e) => [$e->event, $e->reference, $e->value_cents])->all(), 'a cobrança avulsa não é renovação');
    }

    public function test_origin_report_shows_the_funnel_spend_export_and_unfinished_signups(): void
    {
        $sa = User::factory()->superadmin()->create();
        DB::table('site_metrics')->insert([
            ['day' => '2026-11-17', 'kind' => 'entry', 'key_hash' => sha1('a'), 'host' => 'odsign.com.br', 'path' => '/', 'label' => '', 'source' => 'google', 'medium' => 'cpc', 'campaign' => 'contadores', 'click' => 'google', 'referrer' => 'www.google.com', 'count' => 40],
            ['day' => '2026-11-17', 'kind' => 'signup', 'key_hash' => sha1('b'), 'host' => 'odsign.com.br', 'path' => '/', 'label' => '', 'source' => 'google', 'medium' => 'cpc', 'campaign' => 'contadores', 'click' => 'google', 'referrer' => 'www.google.com', 'count' => 3],
            ['day' => '2026-11-17', 'kind' => 'entry', 'key_hash' => sha1('c'), 'host' => 'odsign.com.br', 'path' => '/planos', 'label' => '', 'source' => '', 'medium' => '', 'campaign' => '', 'click' => '', 'referrer' => '', 'count' => 10],
        ]);
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, '1');
        $paying = Account::factory()->create(['settings' => ['signup' => ['at' => now()->toIso8601String(), 'origin' => ['utm' => ['source' => 'google', 'medium' => 'cpc'], 'click' => ['gclid' => 'X1'], 'lp' => 'odsign.com.br']]]]);
        Account::factory()->create(['settings' => ['signup' => ['at' => now()->toIso8601String(), 'origin' => ['utm' => ['source' => 'google'], 'lp' => 'odsign.com.br']]]]);
        Account::factory()->create(['settings' => ['signup' => ['at' => now()->toIso8601String()]]]);
        $tracker = app(ConversionTracker::class);
        $tracker->record($paying, 'ativacao', 'primeiro');
        $tracker->record($paying, 'pagamento_1', 'primeiro', 2900);
        OriginReport::saveSpend('2026-11', 'google', 50000);
        Signup::create(['email' => 'parou@empresa.test', 'first_name' => 'Paulo', 'last_name' => 'Parado', 'origin' => ['utm' => ['source' => 'google']]]);

        $this->actingAs($sa)->get(route('superadmin.origin.index', ['period' => '30d']))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Superadmin/Origin/Index')
                ->where('funnel.rows.0.key', 'google')->where('funnel.rows.0.visits', 40)->where('funnel.rows.0.signups', 3)->where('funnel.rows.0.accounts', 2)
                ->where('funnel.rows.0.activated', 1)->where('funnel.rows.0.paying', 1)->where('funnel.rows.0.revenue', 29)->where('funnel.rows.0.spend', 500)
                ->where('funnel.rows.0.cpa', 250)->where('funnel.rows.0.cac', 500)
                ->where('funnel.totals.visits', 50)->where('funnel.totals.accounts', 3)
                ->where('unfinished.0.email', 'pa***@empresa.test')->where('unfinished.0.origin', 'google'));
        // Por clique de anúncio: só a conta com gclid é do Google; as outras ficam sem origem de clique.
        $this->get(route('superadmin.origin.index', ['dimension' => 'click']))->assertInertia(fn ($p) => $p->where('funnel.rows.0.key', OriginReport::NONE)->where('funnel.rows.1.key', 'google')->where('funnel.rows.1.accounts', 1));

        $csv = $this->get(route('superadmin.origin.export', ['period' => '30d']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Fonte;Visitas;"Cadastros iniciados"', $csv);
        $this->assertStringContainsString('google;40;3;2;1;0;1;29,00', $csv);

        $this->put(route('superadmin.origin.spend'), ['month' => '2026-11', 'source' => 'Meta', 'value' => '120.50'])->assertSessionHas('success');
        $this->assertSame(['google' => 50000, 'meta' => 12050], OriginReport::spend()['2026-11']);
        $this->put(route('superadmin.origin.spend'), ['month' => '2026-11', 'source' => 'meta', 'value' => '0'])->assertSessionHas('success');
        $this->assertSame(['google' => 50000], OriginReport::spend()['2026-11']);

        // Sem o módulo Cobranças, nada do relatório.
        $other = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.billing', 'scope' => 'user', 'scope_id' => $other->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->actingAs($other)->get(route('superadmin.origin.index'))->assertForbidden();
    }

    public function test_emails_signing_and_verify_pages_link_to_the_site_with_their_campaign(): void
    {
        $invite = new EnvelopeNotification('Assine', 'Documento para assinar', ['Olá'], 'Revisar', 'https://app.test/assinar/x', icon: 'assinar', fromName: 'Rita');
        $invite->assertSeeInHtml('utm_source=email-assinatura&amp;utm_medium=email&amp;utm_campaign=convite', false);
        $this->assertStringContainsString('utm_campaign=lembrete', EnvelopeNotification::siteUrl('lembrete'));
        $this->assertStringContainsString('utm_campaign=concluido', EnvelopeNotification::siteUrl('concluido'));
        $this->assertStringContainsString('utm_campaign=aviso', EnvelopeNotification::siteUrl('codigo'));
        $this->get(route('verify.show'))->assertInertia(fn ($p) => $p->where('siteUrl', fn ($u) => str_contains($u, 'utm_source=verificacao')));
    }

    public function test_contact_form_and_checkout_keep_the_origin(): void
    {
        Mail::fake();
        User::factory()->superadmin()->create(['email' => 'equipe@odsign.test']);
        $this->post($this->site('/contato?utm_source=parceiro&parceiro=contab-abc&lp=odsign.com.br%2Fparceiros&ts='.urlencode(self::TS)), [
            'name' => 'Carla Contadora', 'email' => 'carla@contab.test', 'subject' => 'parcerias', 'message' => 'Quero ser parceira do programa.', 't' => time() - 10,
        ])->assertOk();
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => collect($m->details)->contains(fn ($d) => $d['label'] === 'Origem' && str_contains($d['value'], 'parceiro CONTAB-ABC')));

        $admin = User::factory()->create();
        $plan = Plan::factory()->create(['price' => 49, 'is_public' => true, 'active' => true]);
        // Link de contratação vindo de um e-mail: a origem fica na sessão até o pedido (subscriptions.origin).
        $this->actingAs($admin)->get($this->appUrl('/contratar/'.$plan->id, ['utm_source' => 'email', 'utm_campaign' => 'reativacao']))->assertRedirect();
        $this->assertSame('email', session('checkout.origin.utm.source'));
    }
}

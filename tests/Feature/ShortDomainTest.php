<?php

namespace Tests\Feature;

use App\Http\Middleware\AppHeaders;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Partner;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\Notifier;
use App\Services\Sms\SmsActions;
use App\Services\WhatsApp\PlainTexts;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\WhatsAppActions;
use App\Support\ShortLink;
use App\Support\SignupOrigin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MakesShortLinks;
use Tests\TestCase;

/** Domínio curto (ods.li, routes/short.php): os links do app saem por ele com o interruptor ligado, e ele só redireciona. */
class ShortDomainTest extends TestCase
{
    use MakesShortLinks;

    protected const TOKEN = 'k3J9xQ2mWvR';

    protected function recipient(): Recipient
    {
        $sender = User::factory()->create();
        $envelope = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato']);

        return Recipient::create(['envelope_id' => $envelope->id, 'name' => 'Maria', 'email' => 'maria@teste.test']);
    }

    /** O esquema é o do APP_URL (http nos testes, https na produção). */
    protected function shortBase(): string
    {
        return parse_url((string) config('app.url'), PHP_URL_SCHEME).'://ods.li';
    }

    public function test_the_app_links_only_leave_by_the_short_domain_with_the_switch_on(): void
    {
        $app = rtrim((string) config('app.url'), '/');
        $r = $this->recipient();
        $partner = Partner::create(['name' => 'Contador', 'code' => 'CONTADOR', 'commission_pct' => 10, 'active' => true]);
        $referral = app(Referrals::class);
        $code = $referral->codeFor(User::factory()->create()->account);
        $links = fn () => [
            $r->signingUrl(self::TOKEN), ShortLink::signing(self::TOKEN), PlainTexts::link(self::TOKEN), SmsActions::examples()['link'], WhatsAppActions::linkBase(),
            $partner->link(), ShortLink::referral($code, Referrals::address($code)),
        ];

        $this->assertFalse(ShortLink::on(), 'nasce desligado');
        $this->assertSame([
            "{$app}/assinar/".self::TOKEN, "{$app}/s/".self::TOKEN, "{$app}/s/".self::TOKEN, "{$app}/s/".self::TOKEN, "{$app}/assinar/",
            'https://odsign.com.br/?parceiro=CONTADOR', "https://odsign.com.br/?indicacao={$code}",
        ], $links());

        $this->appLinksOn();
        $s = $this->shortBase();
        $this->assertSame(["{$s}/s/".self::TOKEN, "{$s}/s/".self::TOKEN, "{$s}/s/".self::TOKEN, "{$s}/s/".self::TOKEN, "{$s}/s/", "{$s}/p/CONTADOR", "{$s}/i/{$code}"], $links());

        // A saída de emergência: os próximos voltam na hora ao endereço do app.
        $this->appLinksOn(false);
        $this->assertSame("{$app}/s/".self::TOKEN, ShortLink::signing(self::TOKEN));
    }

    /** Verificação, entrar e senha continuam no odsign.com.br: o comprovante é lido por anos, e o de senha é da conta. */
    public function test_the_other_links_stay_on_the_app_and_on_the_verification_domain(): void
    {
        $this->appLinksOn();
        $sha = hash('sha256', 'contrato final');

        $this->assertStringContainsString('verificar.odsign.com.br/'.$sha, ShortLink::verify($sha));
        foreach (['login', 'home', 'password.request', 'settings.plan'] as $route) {
            $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/', Notifier::url($route).'/', $route);
        }
    }

    public function test_the_short_domain_only_redirects_and_leaves_no_trace(): void
    {
        $app = rtrim((string) config('app.url'), '/');
        $r = $this->recipient();
        $token = $r->issueToken();
        $sha = hash('sha256', 'contrato final');
        $before = [DB::table('sessions')->count(), ActivityLog::count()];

        foreach ([
            "s/{$token}" => "{$app}/assinar/{$token}",
            // Tokens antigos, de 40 letras.
            's/'.str_repeat('a', 40) => "{$app}/assinar/".str_repeat('a', 40),
            'i/ABC1234' => 'https://odsign.com.br/?indicacao=ABC1234',
            'i/ABC1234?utm_source=whats&indicacao=OUTRO' => 'https://odsign.com.br/?indicacao=ABC1234&utm_source=whats',
            'p/contador?utm_campaign=natal' => 'https://odsign.com.br/?parceiro=contador&utm_campaign=natal',
            'v/'.ShortLink::verifyCode($sha) => Notifier::url('verify.show', ShortLink::verifyCode($sha)),
            'marca/favicon' => "{$app}/marca/favicon",
            '' => 'https://odsign.com.br/',
        ] as $path => $to) {
            $response = $this->visit($path)->assertStatus(302)->assertRedirect($to)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertSame([], $response->headers->getCookies(), "nenhum cookie em /{$path}");
        }
        $this->visit("s/{$token}")->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($before, [DB::table('sessions')->count(), ActivityLog::count()]);
        // O token continua só como hash: o endereço curto não é guardado em lugar nenhum.
        foreach (['short_urls', 'short_url_records', 'retired_short_codes', 'recipients', 'settings'] as $table) {
            $this->assertStringNotContainsString($token, DB::table($table)->get()->toJson(), $table);
        }
        $this->visit('robots.txt')->assertOk()->assertSee('Disallow: /s/');
    }

    public function test_the_page_of_a_link_that_does_not_open_and_no_app_page_on_the_domain(): void
    {
        foreach (['nao-existe', 's/curto', 'login', 'superadmin', 'configuracoes/plano', 'api/v1/envelopes', 'links-curtos', 'up', 'x'] as $path) {
            $response = $this->visit($path)->assertNotFound()->assertInertia(fn ($p) => $p->component('ShortLink')->where('reason', 'missing')->where('domain', 'ods.li')->has('reportUrl'));
            $this->assertSame([], $response->headers->getCookies(), $path);
        }
        $this->post('https://ods.li/s/'.self::TOKEN)->assertNotFound();
        // Nenhuma rota do domínio passa pelo grupo web: sem sessão, CSRF nem conta.
        $routes = collect(Route::getRoutes())->filter(fn ($r) => $r->getDomain() === 'ods.li');
        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            $this->assertStringStartsWith('short.', (string) $route->getName());
            $this->assertContains(AppHeaders::class, $route->gatherMiddleware());
            $this->assertNotContains('web', $route->gatherMiddleware(), $route->uri());
        }
    }

    /** O botão do modelo faz parte do que a Meta aprova: o endereço novo é um modelo novo, e o antigo segue valendo. */
    public function test_whatsapp_models_with_the_short_button_get_a_new_name_and_the_old_ones_keep_working(): void
    {
        $app = rtrim((string) config('app.url'), '/');
        $actions = ['signing_invite', 'signing_reminder', 'envelope_completed'];
        $url = fn (string $name) => collect(TemplateBuilder::build(['name' => $name, 'language' => 'pt_BR'] + WhatsAppActions::recommended()[$name])['payload']['components'])->firstWhere('type', 'BUTTONS')['buttons'][0]['url'];
        $this->assertSame(array_keys(WhatsAppActions::SHORT_NAMES), array_map(WhatsAppActions::recommendedFor(...), $actions));
        $old = WhatsAppActions::recommended();
        $this->assertSame("{$app}/assinar/{{1}}", $url('odsign_convite_v2'));

        $this->appLinksOn();
        $this->assertSame(['odsign_convite_v3', 'odsign_lembrete_v3', 'odsign_concluido_v4'], array_map(WhatsAppActions::recommendedFor(...), $actions));
        $new = WhatsAppActions::recommended();
        $this->assertCount(count($old), $new);
        foreach (WhatsAppActions::SHORT_NAMES as $before => $after) {
            $this->assertArrayNotHasKey($before, $new);
            $this->assertSame($old[$before], $new[$after], 'o mesmo texto');
            $this->assertSame($this->shortBase().'/s/{{1}}', $url($after));
            // O texto de um modelo já criado continua achado pelos dois nomes.
            $this->assertSame([$old[$before], $old[$before]], [WhatsAppActions::textOf($before), WhatsAppActions::textOf($after)]);
        }
        $this->assertSame('odsign_codigo', WhatsAppActions::recommendedFor('login_code'), 'sem botão com link, o modelo é o mesmo');
        // Os botões aprovados antes, com o endereço do app, seguem reconhecidos com o interruptor ligado.
        foreach (["{$app}/assinar/{{1}}", "{$app}/s/{{1}}", $this->shortBase().'/s/{{1}}'] as $button) {
            $this->assertSame('link', WhatsAppActions::buttonVariable($button), $button);
        }
        $this->assertNull(WhatsAppActions::buttonVariable($this->shortBase().'/{{1}}'), 'o link de um cliente não é o de assinatura');
    }

    public function test_the_switch_is_in_the_general_settings_and_recorded(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('shortDomain', 'ods.li')->where('settings.short_links', false));

        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'short_links' => true])->assertSessionHasNoErrors();
        $this->assertTrue(ShortLink::on());
        $this->assertSame('1', ActivityLog::where('action', 'setting_changed')->latest('id')->first()->changes[ShortLink::SETTING]);
        $this->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('settings.short_links', true));
        // Quem salva outra coisa, com uma tela antiga, não mexe no interruptor.
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign'])->assertSessionHasNoErrors();
        $this->assertTrue(ShortLink::on());
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'short_links' => false]);
        $this->assertFalse(ShortLink::on());
    }

    /** Sem SHORT_DOMAIN (a produção até o domínio estar pronto), nada muda, mesmo com o interruptor gravado. */
    public function test_without_the_domain_everything_stays_as_before(): void
    {
        $this->appLinksOn();
        $this->linksOn();
        config(['site.short_domain' => '']);
        $app = rtrim((string) config('app.url'), '/');

        $this->assertFalse(ShortLink::on());
        $this->assertSame("{$app}/s/".self::TOKEN, ShortLink::signing(self::TOKEN));
        $this->assertSame([["{$app}/assinar/", "{$app}/s/"]], array_values(WhatsAppActions::buttonBases()));
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->get(route('links.index'))->assertNotFound();
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.links', false));
        $this->actingAs(User::factory()->superadmin()->create())->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('shortDomain', null)->where('settings.short_links', false));
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'short_links' => false])->assertSessionHasNoErrors();
        config(['site.short_domain' => 'ods.li']);
        $this->assertTrue(ShortLink::on(), 'sem o domínio, a tela não mexe no que está gravado');
    }

    /** Quem chega pelo domínio curto não veio "de outro site". */
    public function test_the_short_domain_is_ours_in_the_signup_origin(): void
    {
        $this->assertTrue(SignupOrigin::own('ods.li'));
        $this->assertNull(SignupOrigin::domain('https://ods.li/i/ABC'));
        $this->assertSame('outro.com.br', SignupOrigin::domain('https://outro.com.br/x'));
    }

    public function test_the_domain_has_its_own_limit_of_requests(): void
    {
        for ($i = 0; $i < 240; $i++) {
            $this->visit('nao-existe-'.$i)->assertNotFound();
        }
        $this->visit('nao-existe')->assertStatus(429);
        $this->visit('s/'.self::TOKEN)->assertRedirect();
    }
}

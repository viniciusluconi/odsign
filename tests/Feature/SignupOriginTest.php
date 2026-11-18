<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Signup;
use App\Models\User;
use App\Support\LegalInfo;
use App\Support\SignupOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Tests\Concerns\UsesAuthDomain;
use Tests\TestCase;

/**
 * Origem do cadastro público (App\Support\SignupOrigin): a campanha (UTM) e o endereço de chegada viajam pela URL do site
 * até o secure., sem cookie, e ficam no cadastro, na conta e no Superadmin, para medir anúncios e links.
 */
class SignupOriginTest extends TestCase
{
    use UsesAuthDomain;

    protected const UTM = ['utm_source' => 'youtube', 'utm_medium' => 'video', 'utm_campaign' => 'teste-30s'];

    /** Momento da chegada nos testes (o ts que o servidor acrescenta a quem entra direto, sem passar pelo site). */
    protected const TS = '2026-11-18T14:03:05Z';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 14:03:05');
    }

    public function test_campaign_from_the_site_reaches_the_signup_the_account_and_the_superadmin(): void
    {
        $this->signupReady();
        // O "Comece grátis" do site (odsign.com.br/cadastro) leva a campanha e de onde a pessoa chegou ao app.
        $arrival = ['lp' => config('site.domain').'/cadastro', 'src' => 'www.youtube.com', 'ts' => self::TS, 'ref' => 'www.youtube.com/watch'];
        $appEntry = $this->get('http://'.config('site.domain').'/cadastro?'.http_build_query(self::UTM), ['Referer' => 'https://www.youtube.com/watch?v=abc123'])
            ->assertRedirect($this->appUrl('/cadastro', self::UTM + $arrival))->headers->get('Location');
        // O app cria o estado e manda ao secure. com a origem.
        $secure = $this->get($appEntry)->assertRedirect()->headers->get('Location');
        $this->assertSame(self::AUTH_HOST, parse_url($secure, PHP_URL_HOST));
        parse_str((string) parse_url($secure, PHP_URL_QUERY), $query);
        $this->assertSame(self::UTM + $arrival, Arr::except($query, ['state']));
        $this->get($secure)->assertOk();

        $expected = ['utm' => ['source' => 'youtube', 'medium' => 'video', 'campaign' => 'teste-30s'], 'lp' => config('site.domain').'/cadastro', 'src' => 'www.youtube.com', 'ts' => self::TS, 'ref' => 'www.youtube.com/watch'];
        $this->inertiaPost(route('signup.start'), ['email' => 'origem@empresa.test']);
        $this->assertSame($expected, Arr::except(Signup::sole()->origin, ['at']), 'o cadastro guarda a origem desde o e-mail');
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Pessoa', 'last_name' => 'Origem', 'company' => 'Empresa Origem', 'phone' => '(11) 98765-4330', 'password' => '123456']);
        $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()])->assertStatus(409);

        $account = User::where('email', 'origem@empresa.test')->sole()->account;
        $this->assertSame($expected, Arr::except($account->settings['signup']['origin'], ['at']));
        $this->assertArrayHasKey('ip', $account->settings['signup'], 'o resto do registro do cadastro não muda');

        $this->actingAs(User::factory()->superadmin()->create())
            ->get($this->appUrl(route('superadmin.accounts.show', $account, false)))
            ->assertInertia(fn ($p) => $p->where('account.signup_origin', 'youtube · video · teste-30s · entrou por '.config('site.domain').'/cadastro · vindo de www.youtube.com'));
    }

    public function test_checkout_and_the_detour_through_the_app_keep_the_campaign(): void
    {
        $this->signupReady();
        $paid = Plan::factory()->create(['name' => 'Pro', 'price' => 99, 'is_public' => true, 'active' => true]);
        // Botão de um plano no site (/contratar/{plano}): o plano e a campanha seguem para o cadastro.
        // Vindo do site, o lp, o src e o ts já vêm na URL (resources/js/site/campaign.ts) e seguem como estão.
        $site = ['lp' => 'odsign.com.br/planos', 'ts' => '2026-11-18T13:59:00Z'];
        $this->get($this->appUrl('/contratar/'.$paid->id, ['utm_source' => 'instagram', 'utm_campaign' => 'bio'] + $site), ['Referer' => 'https://odsign.com.br/'])
            ->assertRedirect($this->appUrl('/cadastro', ['plano' => $paid->id, 'utm_source' => 'instagram', 'utm_campaign' => 'bio'] + $site + ['ref' => 'odsign.com.br']));
        // Tela do cadastro aberta direto no secure. (sem o estado): o desvio pelo app não perde a campanha, e quem entrou
        // por ali ganha a página de entrada e o momento da chegada.
        $this->get(route('signup', ['utm_source' => 'google', 'utm_medium' => 'cpc']))
            ->assertRedirect($this->appUrl('/cadastro', ['utm_source' => 'google', 'utm_medium' => 'cpc', 'lp' => self::AUTH_HOST.'/cadastro', 'ts' => self::TS]));
        // Sem campanha e sem endereço de chegada, nada é acrescentado.
        $this->get($this->appUrl('/contratar/'.$paid->id))->assertRedirect($this->appUrl('/cadastro', ['plano' => $paid->id]));
    }

    public function test_only_clean_values_travel_and_the_app_itself_is_not_an_origin(): void
    {
        $request = Request::create('/cadastro', 'GET', [
            'utm_source' => '<script>alert(1)</script>', 'utm_medium' => str_repeat('a', 101), 'utm_campaign' => ' natal 2026 ',
            'utm_content' => 'video+30s', 'utm_term' => ['lista'], 'outro' => 'x',
        ], [], [], ['HTTP_REFERER' => 'https://www.google.com/search?q=assinatura+digital']);
        $this->assertSame(['utm_campaign' => 'natal 2026', 'utm_content' => 'video+30s', 'lp' => 'localhost/cadastro', 'src' => 'www.google.com', 'ts' => self::TS, 'ref' => 'www.google.com/search'], SignupOrigin::query($request));

        // Navegação dentro do próprio app ou do login não conta como origem.
        foreach ([rtrim((string) config('app.url'), '/').'/login', 'https://'.self::AUTH_HOST.'/cadastro'] as $referer) {
            $this->assertSame([], SignupOrigin::query(Request::create('/cadastro', 'GET', [], [], [], ['HTTP_REFERER' => $referer])));
        }
        // O ref que já veio na URL vale mais que o Referer e perde o esquema e a consulta.
        $this->assertSame(['ref' => 'odsign.com.br/planos'], SignupOrigin::query(Request::create('/cadastro', 'GET', ['ref' => 'https://odsign.com.br/planos?x=1'], [], [], ['HTTP_REFERER' => 'https://outro.test/'])));

        $this->assertNull(SignupOrigin::normalize(['utm' => 'youtube', 'ref' => 'javascript:alert(1)']));
        $this->assertSame('youtube · teste-30s · de odsign.com.br', SignupOrigin::label(['utm' => ['source' => 'youtube', 'campaign' => 'teste-30s', 'medium' => '<b>'], 'ref' => 'odsign.com.br']));
        $this->assertNull(SignupOrigin::label(null));
    }

    /** Política de privacidade 2.9: o dado, a finalidade com a base legal e a campanha que viaja sem cookie. */
    public function test_privacy_policy_explains_the_signup_origin(): void
    {
        $this->assertSame('2.10', LegalInfo::VERSION);

        $this->get('http://'.config('site.domain').'/privacidade')->assertOk()
            ->assertSee('Versão 2.10')->assertSee('Vigente desde 16/11/2026')
            ->assertSeeInOrder([
                '3.1. Clientes e usuários da plataforma',
                '<li id="origem-do-cadastro"><strong>Origem do cadastro:</strong>',
                'a campanha do link que trouxe você (os parâmetros UTM, como o nome do anúncio)',
                'só o domínio e o caminho, sem o restante do endereço',
                'não são compartilhados com plataformas de anúncios',
                '<td>Medir quais anúncios e links trazem novos clientes, pela origem do cadastro</td><td>Legítimo interesse (art. 7º, IX)</td>',
                'seguem de uma página para outra no próprio endereço dos links, sem cookie nem armazenamento no navegador, até o cadastro (<a href="#origem-do-cadastro">seção 3.1</a>)',
            ], false);
    }

    public function test_a_later_visit_without_a_campaign_keeps_the_campaign_already_stored(): void
    {
        $session = $this->app['session']->driver();
        $visit = function (array $query) use ($session): Request {
            $request = Request::create('/cadastro', 'GET', $query);
            $request->setLaravelSession($session);
            SignupOrigin::remember($request);

            return $request;
        };

        $visit(['utm_source' => 'youtube', 'utm_campaign' => 'teste-30s']);
        $request = $visit(['ref' => 'odsign.com.br']);
        $this->assertSame(['utm' => ['source' => 'youtube', 'campaign' => 'teste-30s']], Arr::except(SignupOrigin::stored($request), ['at', 'lp', 'ts']), 'só o ref não apaga a campanha');

        $request = $visit(['utm_source' => 'instagram', 'ref' => 'odsign.com.br']);
        $this->assertSame(['utm' => ['source' => 'instagram'], 'ref' => 'odsign.com.br'], Arr::except(SignupOrigin::stored($request), ['at', 'lp', 'ts']), 'outra campanha substitui');
    }
}

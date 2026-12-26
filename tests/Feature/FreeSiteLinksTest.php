<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FreeLinkUse;
use App\Models\Integration;
use App\Models\Setting;
use App\Models\ShortUrl;
use App\Models\ShortUrlRecord;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Links\FreeLinks;
use App\Services\Links\ShortUrls;
use App\Services\Links\WebRisk;
use App\Support\Network;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesShortLinks;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** Links curtos grátis do site, sem conta: 3 por pessoa, contados aqui pela rede e pelo navegador de quem está no site. */
class FreeSiteLinksTest extends TestCase
{
    use MakesShortLinks, TestPlans;

    protected const KEY = 'chave-de-teste-do-site-0123456789';

    protected const HOME = '203.0.113.7';

    /** @var list<string> os endereços perguntados ao Google */
    protected array $asked = [];

    protected array $dangerous = ['golpe.com.br'];

    protected int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        config(['site.key' => self::KEY]);
        Carbon::setTestNow('2026-12-26 15:00:00');
        Http::preventStrayRequests();
        Http::fake(['webrisk.googleapis.com/*' => function (HttpRequest $r) {
            parse_str((string) preg_replace('/threatTypes=[A-Z_]+&/', '', (string) parse_url($r->url(), PHP_URL_QUERY)), $q);
            $this->asked[] = $q['uri'];

            return $this->status !== 200 ? Http::response([], $this->status)
                : Http::response(in_array(parse_url($q['uri'], PHP_URL_HOST), $this->dangerous, true) ? ['threat' => ['threatTypes' => ['SOCIAL_ENGINEERING']]] : []);
        }]);
        $this->allOn();
    }

    /** O interruptor, a funcionalidade para todos e o Google Web Risk. */
    protected function allOn(): void
    {
        $this->linksOn();
        Setting::put(FreeLinks::SETTING, '1');
        $this->google();
    }

    protected function google(bool $on = true): void
    {
        Integration::updateOrCreate(['type' => WebRisk::TYPE], ['active' => $on, 'credentials' => ['api_key' => 'chave-de-teste-do-web-risk-sem-valor-0001']]);
    }

    /** Um navegador novo a cada letra. */
    protected function browser(string $letter): string
    {
        return str_repeat($letter, 32);
    }

    protected function free(string $ip = self::HOME, ?string $browser = null, mixed $url = 'https://www.exemplo.com.br/pagina?utm_source=site'): TestResponse
    {
        return $this->postJson('/api/public/site/links', ['url' => $url, 'browser' => $browser], ['X-Site-Key' => self::KEY, 'X-Visitor-Ip' => $ip, 'X-Visitor-Agent' => 'Mozilla/5.0']);
    }

    protected function assertOver(TestResponse $response): void
    {
        $response->assertStatus(429)->assertExactJson(['message' => 'Os 3 links grátis deste navegador ou desta rede de internet já foram criados.', 'over' => true, 'left' => 0]);
    }

    // ---------------------------------------------------------------- os 3 links

    public function test_three_links_with_a_drawn_ending_and_then_no_more(): void
    {
        $activities = ActivityLog::count();
        foreach ([2, 1, 0] as $left) {
            $response = $this->free(browser: $this->browser('a'))->assertCreated()->assertJsonPath('left', $left)->assertHeader('Cache-Control', 'no-store, private');
            $this->assertMatchesRegularExpression('#^https?://ods\.li/[bcdfghjkmnpqrstvwxyz23456789]{7}$#', $response->json('link'));
            $this->visit(basename($response->json('link')))->assertRedirect('https://www.exemplo.com.br/pagina?utm_source=site');
        }
        $this->asked = [];
        $this->assertOver($this->free(browser: $this->browser('a')));
        $this->assertSame([], $this->asked, 'no limite, nem o Google é consultado');

        // Sem conta, sem limite de plano, sem fatura e sem linha em Atividades.
        $this->assertSame([3, 3, 0, $activities], [ShortUrl::count(), ShortUrl::whereNull('account_id')->whereNull('user_id')->where('custom', false)->whereNotNull('checked_at')->count(), ShortUrlRecord::count(), ActivityLog::count()]);
    }

    /** Trocar só o navegador, ou só a rede, não dá mais links. */
    public function test_the_network_and_the_browser_are_counted_apart(): void
    {
        $a = $this->browser('a');
        $this->free(self::HOME, $a)->assertJsonPath('left', 2);
        $this->free(self::HOME, $this->browser('b'))->assertJsonPath('left', 1);
        $this->free('198.51.100.4', $a)->assertJsonPath('left', 1);
        $this->free('198.51.100.5', $a)->assertJsonPath('left', 0);
        $this->assertOver($this->free('198.51.100.6', $a));
        $this->free(self::HOME)->assertJsonPath('left', 0);
        $this->assertOver($this->free(self::HOME, $this->browser('c')));
        // Outra pessoa, em outro lugar.
        $this->free('198.51.100.7', $this->browser('d'))->assertJsonPath('left', 2);
    }

    /** No IPv6, a casa tem um /64 inteiro: mudar de endereço dentro dele não recomeça a conta. */
    public function test_a_whole_home_in_ipv6_is_one_network(): void
    {
        foreach (['2001:db8:12:34::1', '2001:db8:12:34:aaaa::2', '2001:db8:12:34:ffff:ffff:ffff:3'] as $ip) {
            $this->free($ip)->assertCreated();
        }
        $this->assertOver($this->free('2001:db8:12:34:1:2:3:4'));
        $this->free('2001:db8:12:35::1')->assertJsonPath('left', 2);

        $this->assertSame(Network::prefix('203.0.113.7'), Network::prefix('::ffff:203.0.113.7'));
        $this->assertNotSame(Network::prefix('203.0.113.7'), Network::prefix('::ffff:203.0.113.8'));
        $this->assertSame(['cb007107', 'cb0071', '20010db800120034', ''], [Network::prefix('203.0.113.7'), Network::prefix('203.0.113.7', 3), Network::prefix('2001:db8:12:34::1'), Network::prefix('lixo')]);
    }

    public function test_the_network_starts_over_in_30_days_and_the_browser_in_a_year(): void
    {
        $a = $this->browser('a');
        foreach (range(1, 3) as $i) {
            $this->free(browser: $a)->assertCreated();
        }
        $this->travel(FreeLinks::NETWORK_DAYS)->days();
        $this->assertOver($this->free(browser: $a));
        $this->free(browser: $this->browser('b'))->assertJsonPath('left', 2);

        $this->travel(FreeLinks::BROWSER_DAYS - FreeLinks::NETWORK_DAYS)->days();
        $this->free(browser: $a)->assertJsonPath('left', 2);
        $this->assertSame(1, FreeLinkUse::max('used'), 'as contas vencidas recomeçaram do zero');

        $this->travel(FreeLinks::BROWSER_DAYS)->days();
        $this->artisan('model:prune', ['--model' => [FreeLinkUse::class]])->assertSuccessful();
        $this->assertSame(0, FreeLinkUse::count());
    }

    /** O que foi recusado não gasta nenhum dos 3, e sem a resposta do Google nenhum link anônimo nasce. */
    public function test_a_refused_address_does_not_spend_a_link(): void
    {
        $error = fn (mixed $url) => $this->free(url: $url)->assertStatus(422)->json('errors.url.0');
        $this->assertSame('Cole o endereço que você quer encurtar.', $error(''));
        $this->assertSame('Este endereço é de outro encurtador. Use o endereço final da página.', $error('https://bit.ly/abc'));
        $this->assertSame('Este já é um link curto.', $error('ods.li/abc'));
        $this->assertSame(ShortUrls::DANGEROUS, $error('https://golpe.com.br/premio'));
        $error(['https://www.exemplo.com.br/']);
        $this->status = 503;
        $this->assertSame('Não foi possível conferir este endereço agora. Tente de novo em instantes.', $error('https://www.exemplo.com.br/'));
        $this->assertSame([0, 0], [ShortUrl::count(), FreeLinkUse::count()]);

        $this->status = 200;
        $this->free(url: 'www.exemplo.com.br')->assertCreated()->assertJsonPath('left', 2);
        $this->assertSame('https://www.exemplo.com.br', ShortUrl::sole()->url);
        $this->free(browser: 'curto')->assertStatus(422)->assertJsonValidationErrors('browser');
    }

    // ---------------------------------------------------------------- quando aparece no site

    public function test_the_site_only_offers_it_with_everything_ready(): void
    {
        $offered = fn () => $this->getJson('/api/public/site')->assertOk()->json('free_links');
        $this->assertSame(['limit' => 3], $offered());

        foreach ([
            'o interruptor' => fn (bool $on) => Setting::put(FreeLinks::SETTING, $on ? '1' : '0'),
            'os Links curtos para todos' => fn (bool $on) => $this->linksOn($on),
            'o Google Web Risk' => fn (bool $on) => $this->google($on),
            'o domínio curto' => fn (bool $on) => config(['site.short_domain' => $on ? 'ods.li' : '']),
        ] as $what => $turn) {
            $turn(false);
            $this->assertNull($offered(), "sem {$what}");
            $this->free()->assertStatus(503)->assertJsonPath('message', 'A criação de links grátis está fora do ar. Tente de novo mais tarde.');
            $turn(true);
        }
        $this->assertSame(0, ShortUrl::count());
        $this->free()->assertCreated();
    }

    /** A janela do limite lê daqui quantos links cada plano tem. */
    public function test_the_plans_bring_their_links_to_the_window_of_the_limit(): void
    {
        $this->testPlans();
        $limits = collect($this->getJson('/api/public/site')->assertOk()->json('plans.offers'))->pluck('limits');
        $this->assertNotEmpty($limits);
        $limits->each(fn (array $l) => $this->assertArrayHasKey('short_links', $l));
    }

    public function test_only_the_site_can_ask(): void
    {
        $this->postJson('/api/public/site/links', ['url' => 'https://www.exemplo.com.br/'])->assertStatus(401);
        config(['site.key' => '']);
        $this->free()->assertStatus(503);
        $this->assertSame(0, ShortUrl::count());
    }

    public function test_the_switch_is_in_the_general_settings_and_says_what_is_missing(): void
    {
        Setting::put(FreeLinks::SETTING, '0');
        $this->google(false);
        $sa = User::factory()->superadmin()->create();
        $page = fn () => $this->actingAs($sa)->get(route('superadmin.settings.general'))->assertOk();
        $page()->assertInertia(fn ($p) => $p->where('settings.free_links', false)->where('freeLinks.limit', 3)->has('freeLinks.issues', 1)->where('freeLinks.issues.0', fn (string $i) => str_contains($i, 'Web Risk')));

        $save = fn (array $data = []) => $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign'] + $data)->assertSessionHasNoErrors();
        $save(['free_links' => true]);
        $this->assertSame([true, '1'], [FreeLinks::on(), ActivityLog::where('action', 'setting_changed')->latest('id')->first()->changes[FreeLinks::SETTING]]);
        $save();
        $this->assertTrue(FreeLinks::on(), 'uma tela antiga, sem o campo, não mexe nele');
        $this->google();
        $page()->assertInertia(fn ($p) => $p->where('settings.free_links', true)->has('freeLinks.issues', 0));
        $save(['free_links' => false]);
        $this->assertFalse(FreeLinks::on());
    }

    // ---------------------------------------------------------------- abuso

    public function test_requests_in_a_row_stop_before_reaching_google(): void
    {
        foreach (range(1, 10) as $i) {
            $this->free(url: 'https://golpe.com.br/'.$i)->assertStatus(422);
        }
        $this->free()->assertStatus(429)->assertJsonMissingPath('over')->assertJsonPath('message', 'Muitos pedidos seguidos. Espere um pouco e tente de novo.');
        $this->assertCount(10, $this->asked);
        $this->free('198.51.100.4')->assertCreated();
    }

    /** Quem troca de rede e de navegador a cada pedido para no teto de todos, e a equipe fica sabendo uma vez. */
    public function test_a_ceiling_for_everybody_in_a_day(): void
    {
        $sa = User::factory()->superadmin()->create();
        ShortUrl::insert(array_map(fn (int $i) => ['account_id' => null, 'code' => "teto{$i}", 'custom' => false, 'url' => 'https://www.exemplo.com.br/', 'checked_at' => now(), 'created_at' => now(), 'updated_at' => now()], range(1, FreeLinks::A_DAY)));
        foreach (['a', 'b'] as $letter) {
            $this->assertSame('Muitos links foram criados nas últimas horas. Tente de novo mais tarde.', $this->free(browser: $this->browser($letter))->assertStatus(422)->json('errors.url.0'));
        }
        $this->assertSame(['free'], UserNotification::where('user_id', $sa->id)->where('type', 'platform.short_links')->get()->map(fn ($n) => $n->data['problem'])->all());
        $feed = $this->actingAs($sa)->getJson(route('notifications.feed'))->assertOk();
        $this->assertSame('Os links grátis do site pararam por hoje', collect($feed->json('data') ?? $feed->json('items'))->firstWhere('type', 'platform.short_links')['title']);

        $this->travel(25)->hours();
        $this->free()->assertCreated();
    }

    public function test_the_team_finds_and_blocks_a_free_link(): void
    {
        $sa = User::factory()->superadmin()->create();
        $customer = User::factory()->create(['role' => 'admin', 'account_id' => Account::factory()->create(['plan_id' => $this->testPlans()['Team']->id])->id]);
        $this->short($customer);
        $code = basename($this->free()->json('link'));
        $link = ShortUrl::where('code', $code)->sole();

        $this->actingAs($sa)->get(route('superadmin.short-links.index', ['view' => 'site']))->assertOk()
            ->assertInertia(fn ($p) => $p->has('links.data', 1)->where('links.data.0.label', "ods.li/{$code}")->where('links.data.0.account', null)->where('counts.site', 1)->where('counts.all', 2)->where('views.site', 'Grátis no site'));
        $this->post(route('superadmin.short-links.block', $link), ['blocked' => true])->assertSessionHas('success');
        $this->visit($code)->assertStatus(410);
        // A página dos clientes não o mostra a ninguém.
        $this->actingAs($customer)->get(route('links.index'))->assertInertia(fn ($p) => $p->has('links.data', 1));
        // O código de um link sem conta não volta para ninguém.
        app(ShortUrls::class)->unblock($link->fresh());
        app(ShortUrls::class)->delete($link->fresh());
        $this->assertSame([1, null], [DB::table('retired_short_codes')->count(), DB::table('retired_short_codes')->value('account_id')]);
    }

    /** Quem cria é anônimo: na primeira semana, o destino é conferido todo dia; depois, como os outros. */
    public function test_a_new_free_link_is_checked_every_day_for_a_week(): void
    {
        $sa = User::factory()->superadmin()->create();
        $code = basename($this->free(url: 'https://virou-golpe.com.br/')->json('link'));
        $check = function () {
            $this->asked = [];
            $this->artisan('links:check')->assertSuccessful();

            return array_values(array_diff($this->asked, ['https://ods.li/']));
        };
        $this->assertSame([], $check(), 'acabou de ser conferido');
        $this->travel(25)->hours();
        $this->assertSame(['https://virou-golpe.com.br/'], $check());
        $this->travel(7 * 24 + 1)->hours();
        $this->assertSame(['https://virou-golpe.com.br/'], $check());
        $this->travel(25)->hours();
        $this->assertSame([], $check(), 'depois da primeira semana, só a cada 7 dias');

        $this->travel(7 * 24)->hours();
        $this->dangerous = ['virou-golpe.com.br'];
        $check();
        $this->visit($code)->assertStatus(410);
        $feed = $this->actingAs($sa)->getJson(route('notifications.feed'))->assertOk();
        $alert = collect($feed->json('data') ?? $feed->json('items'))->firstWhere('type', 'platform.short_links');
        $this->assertSame("O link ods.li/{$code}, criado no site, foi bloqueado", $alert['title']);
        $this->assertStringContainsString('Confira os outros links criados no site', $alert['body']);
    }

    // ---------------------------------------------------------------- o que fica guardado

    /** Da contagem ficam só os HMACs. O IP de quem publicou um link vai ao registro de acesso, e o de quem só usou o Fale conosco, não. */
    public function test_nothing_says_who_shortened_what(): void
    {
        config(['logging.access_enabled' => true]);
        $lines = [];
        Log::shouldReceive('channel')->with('access')->andReturnSelf();
        Log::shouldReceive('info')->andReturnUsing(function (string $m, array $c) use (&$lines) {
            $lines[$c['route']] = $c;
        });
        $browser = $this->browser('z');
        $this->free(browser: $browser)->assertCreated();
        $this->postJson('/api/public/site/contact', [], ['X-Site-Key' => self::KEY, 'X-Visitor-Ip' => self::HOME])->assertStatus(422);

        $rows = json_encode([DB::table('free_link_uses')->get(), DB::table('short_urls')->get()]);
        $this->assertSame(2, FreeLinkUse::count());
        foreach ([self::HOME, Network::prefix(self::HOME), $browser, hash('sha256', $browser)] as $trace) {
            $this->assertStringNotContainsString($trace, $rows);
        }
        $this->assertSame(self::HOME, $lines['api.public.site.links']['visitor']);
        $this->assertStringNotContainsString('exemplo.com.br', json_encode($lines), 'nunca o endereço');
        $this->assertArrayNotHasKey('visitor', $lines['api.public.site.contact']);
    }
}

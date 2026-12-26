<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\ShortUrl;
use App\Models\ShortUrlRecord;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\UsageBilling;
use App\Services\FeatureManager;
use App\Services\Links\LinkTarget;
use App\Services\Links\ShortUrls;
use App\Services\Links\WebRisk;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesShortLinks;
use Tests\TestCase;

/** Links curtos dos clientes (ods.li/{código}): quem cria, quantos, com que final, para onde e quando cada um abre. */
class ShortUrlTest extends TestCase
{
    use MakesShortLinks;

    protected const URL = 'https://www.exemplo.com.br/pagina?a=1#parte';

    protected function setUp(): void
    {
        parent::setUp();
        $this->linksOn();
        Carbon::setTestNow('2026-12-10 15:00:00');
    }

    /** @param  array<string, mixed>  $limits */
    protected function customer(array $limits = [], string $role = 'admin'): User
    {
        $plan = Plan::factory()->create($limits + ['max_short_links_month' => 3, 'max_custom_links' => 1]);

        return User::factory()->create(['role' => $role, 'account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
    }

    protected function refused(callable $do, string $field, string $message): void
    {
        try {
            $do();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->errors()[$field][0] ?? json_encode($e->errors(), JSON_UNESCAPED_UNICODE));

            return;
        }
        $this->fail("devia recusar: {$message}");
    }

    // ---------------------------------------------------------------- criar e abrir

    public function test_a_link_is_created_and_opens_the_destination_for_anyone(): void
    {
        $user = $this->customer();

        $this->actingAs($user)->post(route('links.store'), ['url' => self::URL])->assertSessionHasNoErrors()->assertSessionHas('success', 'Link curto criado.');
        $link = ShortUrl::sole();
        $this->assertMatchesRegularExpression('/^[bcdfghjkmnpqrstvwxyz2-9]{7}$/', $link->code, 'sem vogais nem letras que se confundem');
        $this->assertSame([self::URL, false, $user->id, $user->account_id], [$link->url, $link->custom, $link->user_id, $link->account_id]);
        $this->get(route('links.index'))->assertInertia(fn ($p) => $p->component('Links/Index')->where('created', $link->address())->where('domain', 'ods.li')
            ->where('links.data.0.label', "ods.li/{$link->code}")->where('links.data.0.situation', 'active')->where('standing.links', ['used' => 1, 'limit' => 3])->where('standing.prices', null));
        $this->assertStringEndsWith("//ods.li/{$link->code}", $link->address());

        auth()->logout();
        $response = $this->visit($link)->assertRedirect(self::URL)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([], $response->headers->getCookies());
        $this->visit(strtoupper($link->code))->assertRedirect(self::URL);
        $this->get(route('links.index'))->assertRedirect(route('login'));
    }

    public function test_the_page_only_exists_with_the_feature_and_the_domain_on(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.links', true));

        $this->linksOn(false);
        $this->get(route('links.index'))->assertNotFound();
        $this->post(route('links.store'), ['url' => self::URL])->assertNotFound();
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.links', false));

        // Piloto: ligada só para uma conta.
        FeatureOverride::create(['feature_key' => ShortUrls::FEATURE, 'scope' => 'account', 'scope_id' => $user->account_id, 'enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->get(route('links.index'))->assertOk();
        $this->actingAs($this->customer())->get(route('links.index'))->assertNotFound();

        // A chave que o banco ainda não tem conta como ligada nas outras funcionalidades; aqui, não.
        FeatureOverride::query()->delete();
        DB::table('features')->where('key', ShortUrls::FEATURE)->delete();
        app(FeatureManager::class)->flush();
        $this->assertTrue(feature(ShortUrls::FEATURE, $user));
        $this->actingAs($user)->get(route('links.index'))->assertNotFound();
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.links', false));
    }

    // ---------------------------------------------------------------- limite

    public function test_the_monthly_limit_counts_what_was_created_and_turns_on_the_first(): void
    {
        $user = $this->customer(['max_short_links_month' => 2]);
        $first = $this->short($user);
        $this->short($user);
        $this->refused(fn () => $this->short($user), 'url', 'Os 2 links curtos deste mês já foram. Você cria outros a partir do dia 1º.');

        app(ShortUrls::class)->delete($first);
        $this->refused(fn () => $this->short($user), 'url', 'Os 2 links curtos deste mês já foram.');
        $this->assertSame(['used' => 2, 'limit' => 2], app(ShortUrls::class)->standing($user->account)['links'], 'excluir não devolve o limite');

        // A virada é à meia-noite de Brasília, e não à do servidor (UTC).
        Carbon::setTestNow('2027-01-01 02:59:59');
        $this->refused(fn () => $this->short($user), 'url', 'deste mês já foram');
        Carbon::setTestNow('2027-01-01 03:00:00');
        $this->assertSame(0, app(ShortUrls::class)->standing($user->account)['links']['used']);
        $this->short($user);
        $this->assertSame(['2026-12-01' => 2, '2027-01-01' => 1], ShortUrlRecord::orderBy('month')->get()->countBy(fn ($r) => $r->month->toDateString())->all());
    }

    public function test_the_ending_is_apart_from_the_monthly_limit_and_one_at_a_time(): void
    {
        $user = $this->customer(['max_short_links_month' => 1]);
        $this->short($user);
        $custom = $this->short($user, ending: 'minha-loja');
        $this->assertTrue($custom->custom);
        $this->refused(fn () => $this->short($user, ending: 'outra-loja'), 'ending', 'O seu plano inclui 1 final personalizado por vez. Exclua um para criar outro');

        app(ShortUrls::class)->delete($custom);
        $this->assertSame('outra-loja', $this->short($user, ending: 'outra-loja')->code);
        $this->assertSame(['links' => ['used' => 1, 'limit' => 1], 'custom' => ['used' => 1, 'limit' => 1], 'prices' => null, 'cap' => null], app(ShortUrls::class)->standing($user->account));
    }

    /** Excluir e criar sem parar gastaria os bons finais de todos: o final excluído não passa para mais ninguém. */
    public function test_a_plan_with_a_monthly_fee_has_a_ceiling_of_new_endings(): void
    {
        $user = $this->customer();
        foreach (range(1, ShortUrls::NEW_ENDINGS_A_MONTH) as $i) {
            app(ShortUrls::class)->delete($this->short($user, ending: "final-{$i}x"));
        }
        $this->refused(fn () => $this->short($user, ending: 'mais-um'), 'ending', 'A conta já criou 10 finais personalizados neste mês.');
        $this->short($user);
    }

    public function test_the_limits_of_each_plan_are_the_ones_decided(): void
    {
        $limits = Plan::pluck('max_short_links_month', 'name');
        $free = fn () => Plan::where('usage_based', true)->sole()->only(['max_short_links_month', 'max_custom_links']);
        $this->assertSame(['Starter' => 2, 'Team' => 5, 'Business' => 10, 'Corporate' => 15, 'Enterprise' => 20], $limits->only(['Starter', 'Team', 'Business', 'Corporate', 'Enterprise'])->sort()->all());
        $this->assertSame(['max_short_links_month' => null, 'max_custom_links' => null], $free(), 'o Pague pelo uso não tem limite');
        $this->assertSame([1], Plan::where('usage_based', false)->distinct()->pluck('max_custom_links')->all());
        // O catálogo de uma instalação nova diz os mesmos.
        foreach (PlanCatalogSeeder::catalog() as $p) {
            $this->assertSame([$limits[$p['name']], 1], [$p['max_short_links_month'], $p['max_custom_links']], $p['name']);
        }
    }

    /** Um limite próprio da conta vale no lugar do plano, e o menor do plano, para quem já paga, só na renovação (PlanLimits). */
    public function test_the_own_limits_of_an_account_and_the_kept_ones(): void
    {
        $user = $this->customer();
        $account = $user->account;
        $account->update(['custom_limits' => ['max_short_links_month' => 7, 'max_custom_links' => 0]]);
        $this->assertSame([7, 0], [$account->limit('max_short_links_month'), $account->limit('max_custom_links')]);
        $this->refused(fn () => $this->short($user, ending: 'minha-loja'), 'ending', 'O seu plano não inclui final personalizado.');
        $account->update(['custom_limits' => ['max_short_links_month' => 0]]);
        $this->refused(fn () => $this->short($user), 'url', 'O seu plano não inclui links curtos.');

        $account->update(['custom_limits' => null]);
        $sub = Subscription::create(['account_id' => $account->id, 'plan_id' => $account->plan_id, 'status' => 'active', 'value' => 49.9, 'next_due_date' => '2027-01-05']);
        $this->actingAs(User::factory()->superadmin()->create())->put(route('superadmin.plans.update', $account->plan), ['max_short_links_month' => 1] + $account->plan->only(['name', 'price', 'cycle', 'active']))->assertSessionHasNoErrors();
        $this->assertSame(3, $sub->fresh()->account->limit('max_short_links_month'), 'o de antes até renovar');
    }

    // ---------------------------------------------------------------- final personalizado

    /** Sem finais no plano, a página diz o mais barato que os tem, como o cadeado; com o limite próprio da conta, trocar de plano não mudaria nada. */
    public function test_a_plan_without_endings_names_the_cheapest_one_that_has_them(): void
    {
        $user = $this->customer(['max_custom_links' => 0]);
        $plan = fn (string $name, float $price, ?int $endings) => Plan::factory()->create(['name' => $name, 'price' => $price, 'max_custom_links' => $endings, 'active' => true, 'is_public' => true, 'purchasable' => true]);
        Plan::where('is_public', true)->whereKeyNot($user->account->plan_id)->update(['is_public' => false]);
        $plan('Maior', 90, null);
        $this->refused(fn () => $this->short($user, ending: 'minha-loja'), 'ending', 'O seu plano não inclui final personalizado. Ele vem a partir do plano Maior.');
        $plan('Menor', 20, 0);
        $plan('Do meio', 50, 2);
        $this->actingAs($user)->get(route('links.index'))->assertInertia(fn ($p) => $p->where('refusal.link', null)
            ->where('refusal.custom', 'O seu plano não inclui final personalizado. Ele vem a partir do plano Do meio.'));

        $user->account->update(['custom_limits' => ['max_custom_links' => 0]]);
        $this->assertSame('O seu plano não inclui final personalizado.', app(ShortUrls::class)->refusal($user->account->fresh(), true));
    }

    public function test_the_ending_is_normalized_and_the_same_for_capitals(): void
    {
        $user = $this->customer(['max_custom_links' => null]);
        foreach (['Promoção de Natal' => 'promocao-de-natal', 'https://ods.li/Loja-1' => 'loja-1', 'ods.li/abc' => 'abc'] as $typed => $code) {
            $this->assertSame($code, $this->short($user, ending: $typed)->code);
        }
        $this->visit('LOJA-1')->assertRedirect();
        $this->refused(fn () => $this->short($this->customer(), ending: 'LOJA-1'), 'ending', ShortUrls::TAKEN);

        foreach (['ab' => 'Use de 3 a 40', str_repeat('a', 41) => 'Use de 3 a 40', '-loja' => 'sem hífen no começo', 'loja-' => 'sem hífen no começo', 'loja/um' => 'Use só letras', 'loja.um' => 'Use só letras', '🎄🎄🎄🎄' => 'Use de 3 a 40'] as $typed => $message) {
            $this->refused(fn () => $this->short($user, ending: $typed), 'ending', $message);
        }
    }

    /** O domínio é de todos: um final que parece de banco, de órgão público ou da casa serve para golpe. */
    public function test_reserved_endings_are_refused_and_common_words_are_not(): void
    {
        foreach (['senha', 'Pix', 'boleto', 'brand', 'build', 'login', 'minha-senha', 'itau', 'fatura-itau', '1tau', 'nubankfatura', 'nub4nk-premio', 'receita-federal', 'inss', 'whats-app', 'gov-br', 'odsign', 'suporte-odsign', 'orvya'] as $ending) {
            $this->assertTrue(ShortUrls::reserved(str_replace(' ', '-', mb_strtolower($ending))), $ending);
        }
        foreach (['promocao', 'natal2026', 'receita-de-bolo', 'amazonas-turismo', 'internet', 'safra-2026', 'cartorio-silva', 'pix-da-ana', 'cardapio', 'clinica-boa-vista', 'curriculo'] as $ending) {
            $this->assertFalse(ShortUrls::reserved($ending), $ending);
        }
        $user = $this->customer(['max_custom_links' => null]);
        $this->refused(fn () => $this->short($user, ending: 'nubank'), 'ending', 'Este final é reservado. Escolha outro.');

        // Os nomes da casa, só na conta da operação, que tem um Superadmin; os outros reservados, nem nela.
        $team = User::factory()->superadmin()->create(['account_id' => $user->account_id]);
        $this->assertSame('odsign', $this->short($team, ending: 'odsign')->code);
        $this->refused(fn () => $this->short($team, ending: 'odsign-nubank'), 'ending', 'reservado');
        // Nenhuma pasta pública do app fica atrás de um final: o servidor entrega o arquivo antes.
        foreach (glob(public_path('*'), GLOB_ONLYDIR) as $dir) {
            $this->assertTrue(ShortUrls::reserved(basename($dir)), basename($dir));
        }
    }

    public function test_a_deleted_ending_never_goes_to_another_account(): void
    {
        [$user, $other] = [$this->customer(), $this->customer()];
        $this->actingAs($user)->delete(route('links.destroy', $this->short($user, ending: 'minha-loja')))->assertSessionHas('success', 'Link curto excluído.');
        $this->visit('minha-loja')->assertNotFound();
        $this->assertSame(0, ShortUrl::count());
        $this->assertStringNotContainsString('minha-loja', DB::table('retired_short_codes')->get()->toJson().ActivityLog::all()->toJson(), 'só o hash');

        $this->refused(fn () => $this->short($other, ending: 'minha-loja'), 'ending', ShortUrls::TAKEN);
        $this->assertSame('minha-loja', $this->short($user, ending: 'minha-loja')->code, 'a mesma conta o retoma');
        $this->assertSame(0, DB::table('retired_short_codes')->count());

        // O código sorteado também não volta com outro dono.
        $drawn = $this->short($user);
        app(ShortUrls::class)->delete($drawn);
        $this->refused(fn () => $this->short($other, ending: $drawn->code), 'ending', ShortUrls::TAKEN);
        // Da conta excluída, ninguém retoma.
        $user->account->delete();
        $this->refused(fn () => $this->short($other, ending: $drawn->code), 'ending', ShortUrls::TAKEN);
    }

    /** O sorteio nunca traz de volta um código excluído, nem o da própria conta: o link antigo voltaria a abrir, com outro destino. */
    public function test_a_drawn_code_is_never_one_that_was_deleted(): void
    {
        $user = $this->customer();
        $urls = new class(app(FeatureManager::class), app(WebRisk::class)) extends ShortUrls
        {
            /** @var list<string> */
            public static array $draws = ['bcdfghj', 'bcdfghj', 'kmnpqrs'];

            protected static function random(): string
            {
                return array_shift(self::$draws);
            }
        };
        $first = $urls->create($user, self::URL);
        $this->assertSame('bcdfghj', $first->code);
        $urls->delete($first);
        $this->assertSame('kmnpqrs', $urls->create($user, self::URL)->code);
        $this->visit('bcdfghj')->assertNotFound();
        $this->assertSame([1, 2], [DB::table('retired_short_codes')->count(), ShortUrlRecord::count()], 'o novo conta no limite');
    }

    public function test_the_ending_is_checked_while_the_person_types(): void
    {
        $user = $this->customer();
        $check = fn (string $ending) => $this->actingAs($user)->getJson(route('links.ending', ['ending' => $ending]))->assertOk()->json();
        $this->assertSame(['ending' => 'minha-loja', 'problem' => null], $check('Minha Loja'));
        $this->assertSame(['ending' => null, 'problem' => 'Este final é reservado. Escolha outro.'], $check('senha'));
        $this->short($this->customer(), ending: 'ocupado');
        $this->assertSame(['ending' => null, 'problem' => ShortUrls::TAKEN], $check('ocupado'));
    }

    /** Duas contas pedem o mesmo final no mesmo instante: a segunda recebe a recusa, e não um erro. */
    public function test_two_accounts_asking_for_the_same_ending_at_once(): void
    {
        [$user, $other] = [$this->customer(), $this->customer()];
        $urls = new class(app(FeatureManager::class), app(WebRisk::class)) extends ShortUrls
        {
            public ?\Closure $meanwhile = null;

            public function ending(string $typed, Account $account): string
            {
                $code = parent::ending($typed, $account);
                if ($do = $this->meanwhile) {
                    $this->meanwhile = null;
                    $do();
                }

                return $code;
            }
        };
        $urls->meanwhile = fn () => $this->short($other, ending: 'disputado');
        $this->refused(fn () => $urls->create($user, self::URL, 'disputado'), 'ending', ShortUrls::TAKEN);
        $this->assertSame($other->account_id, ShortUrl::sole()->account_id);
        $this->assertSame(1, ShortUrlRecord::count(), 'quem não levou o final não gasta nada');
        $this->short($user);
    }

    // ---------------------------------------------------------------- destino

    /** @return array<string, array{0: string, 1: string}> */
    public static function targets(): array
    {
        return [
            'sem https' => ['www.exemplo.com.br/a', 'https://www.exemplo.com.br/a'],
            'com porta' => ['exemplo.com.br:8443/x', 'https://exemplo.com.br:8443/x'],
            'maiúsculas só no domínio' => ['HTTP://WWW.Exemplo.com.BR/Caminho/A?B=C#D', 'http://www.exemplo.com.br/Caminho/A?B=C#D'],
            'com acento' => ['https://www.exemplo.com.br/ação?q=pão', 'https://www.exemplo.com.br/a%C3%A7%C3%A3o?q=p%C3%A3o'],
            'domínio com acento' => ['https://açaí.com.br/', 'https://'.idn_to_ascii('açaí.com.br').'/'],
            'já codificado' => ['https://exemplo.com.br/a%20b?x=%2F', 'https://exemplo.com.br/a%20b?x=%2F'],
            'aspas e sinais' => ['https://exemplo.com.br/"<x>', 'https://exemplo.com.br/%22%3Cx%3E'],
            'verificação de um documento' => ['https://verificar.odsign.com.br/abc', 'https://verificar.odsign.com.br/abc'],
        ];
    }

    #[DataProvider('targets')]
    public function test_the_destination_is_kept_as_the_browser_needs(string $typed, string $url): void
    {
        $this->assertSame($url, LinkTarget::of($typed));
    }

    public function test_dangerous_or_useless_destinations_are_refused(): void
    {
        config(['app.url' => 'https://app.odsign.com.br']);
        foreach ([
            '' => 'Digite o endereço', 'exemplo' => 'não está completo', 'https://' => 'não está completo', 'https://exemplo..com.br' => 'não está completo',
            'https://exemplo.com.br/a b' => 'não pode ter espaços', 'https://exemplo.com.br\\@golpe.com' => 'não pode ter espaços', "https://exemplo.com.br/\n" => null,
            'javascript:alert(1)' => 'página da internet', 'data:text/html,x' => 'página da internet', 'ftp://exemplo.com.br' => 'página da internet', 'mailto:a@b.com.br' => 'página da internet', 'intent://x#Intent;end' => 'página da internet',
            'https://banco.com.br@golpe.com.br/' => 'usuário e senha', 'https://127.0.0.1/' => 'número de IP', 'https://2130706433/' => 'número de IP', 'https://0x7f.1/' => 'número de IP', 'https://[::1]/' => 'número de IP',
            'http://localhost/' => 'não está completo', 'http://servidor.local/' => 'dentro de uma rede', 'http://painel.internal/x' => 'dentro de uma rede',
            'https://ods.li/abc' => 'já é um link curto', 'https://bit.ly/abc' => 'outro encurtador', 'https://www.tinyurl.com/abc' => 'outro encurtador',
            'https://app.odsign.com.br/assinar/k3J9xQ2mWvR' => 'Copiar link, na página do envelope',
            'https://exemplo.com.br/'.str_repeat('a', 2048) => 'longo demais',
        ] as $typed => $message) {
            $message === null ? $this->assertSame('https://exemplo.com.br/', LinkTarget::of($typed), 'a quebra de linha do fim da colagem sai') : $this->refused(fn () => LinkTarget::of($typed), 'url', $message);
        }
    }

    public function test_only_a_link_with_its_own_ending_changes_destination(): void
    {
        $user = $this->customer();
        [$drawn, $custom] = [$this->short($user), $this->short($user, ending: 'minha-loja')];
        $this->actingAs($user)->put(route('links.update', $drawn), ['url' => 'https://outro.com.br/'])->assertSessionHasErrors(['url' => 'Só dá para trocar o destino de um link com final personalizado. Crie outro link.']);
        $this->put(route('links.update', $custom), ['url' => 'https://127.0.0.1'])->assertSessionHasErrors('url');
        $this->put(route('links.update', $custom), ['url' => 'https://outro.com.br/pagina?cpf=52998224725'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Destino trocado.');
        $this->visit('minha-loja')->assertRedirect('https://outro.com.br/pagina?cpf=52998224725');
        $this->visit($drawn)->assertRedirect('https://www.exemplo.com.br/pagina');
        // No registro, do destino só o domínio.
        $this->assertSame(['url' => 'outro.com.br'], ActivityLog::where('action', 'updated')->where('target_type', 'ShortUrl')->sole()->changes);
        $this->assertStringNotContainsString('52998224725', ActivityLog::all()->toJson());
    }

    // ---------------------------------------------------------------- quem pode

    public function test_the_whole_account_sees_and_only_the_creator_or_an_admin_changes(): void
    {
        $admin = $this->customer();
        $of = fn (string $role) => User::factory()->create(['role' => $role, 'account_id' => $admin->account_id]);
        [$sender, $colleague, $viewer] = [$of('sender'), $of('sender'), $of('viewer')];
        $link = $this->short($sender, ending: 'da-equipe');

        $this->actingAs($viewer)->get(route('links.index'))->assertInertia(fn ($p) => $p->has('links.data', 1)->where('canCreate', false)->where('links.data.0.manages', false));
        $this->post(route('links.store'), ['url' => self::URL])->assertForbidden();
        foreach ([$viewer, $colleague] as $person) {
            $this->actingAs($person)->delete(route('links.destroy', $link))->assertForbidden();
            $this->put(route('links.update', $link), ['url' => 'https://outro.com.br'])->assertForbidden();
        }
        $this->actingAs($sender)->put(route('links.update', $link), ['url' => 'https://outro.com.br'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete(route('links.destroy', $link))->assertSessionHasNoErrors();
        $this->assertModelMissing($link);
    }

    public function test_the_list_searches_by_link_and_destination(): void
    {
        $user = $this->customer(['max_short_links_month' => null]);
        $this->short($user, 'https://loja.com.br/natal', 'natal');
        $this->short($user, 'https://blog.com.br/receitas_2026');
        $this->short($this->customer(), 'https://loja.com.br/de-outra-conta');
        $found = fn (string $q) => collect($this->actingAs($user)->get(route('links.index', ['q' => $q]))->viewData('page')['props']['links']['data'])->pluck('url')->all();
        $this->assertCount(2, $found(''));
        $this->assertSame(['https://loja.com.br/natal'], $found('loja'));
        $this->assertSame(['https://loja.com.br/natal'], $found('https://ods.li/natal'));
        $this->assertSame(['https://blog.com.br/receitas_2026'], $found('receitas_'));
        $this->assertSame(['https://blog.com.br/receitas_2026'], $found('receitas%'), 'o % não casa com tudo');
        $this->assertSame([], $found('nada'));
    }

    // ---------------------------------------------------------------- quando não abre

    public function test_links_keep_opening_with_the_sending_paused_but_no_new_one_is_created(): void
    {
        $user = $this->customer();
        [$link, $custom] = [$this->short($user), $this->short($user, ending: 'minha-loja')];
        $user->account->suspendAwaitingPlan('free');

        $this->visit($link)->assertRedirect();
        $this->visit($custom)->assertRedirect();
        $this->refused(fn () => $this->short($user), 'url', 'O período grátis terminou. Para voltar a criar links curtos, um administrador da conta precisa contratar um plano');
        $this->actingAs($user)->get(route('links.index'))->assertOk()->assertInertia(fn ($p) => $p->where('refusal.link', fn ($t) => str_contains((string) $t, 'período grátis'))->where('links.data.0.situation', 'active'));
    }

    /** A conta que a equipe fechou: nenhum link dela abre, e quem recebeu não fica sabendo o motivo. */
    public function test_the_links_of_an_account_suspended_by_the_team_do_not_open(): void
    {
        $user = $this->customer();
        $link = $this->short($user);
        $user->account->setStatusByTeam(false);
        $this->visit($link)->assertNotFound()->assertInertia(fn ($p) => $p->component('ShortLink')->where('reason', 'paused')->missing('account'));
        $user->account->fresh()->setStatusByTeam(true);
        $this->visit($link)->assertRedirect();
    }

    public function test_a_plan_with_fewer_endings_keeps_the_oldest_and_says_so_before(): void
    {
        $user = $this->customer(['max_custom_links' => 3]);
        $links = collect(['primeiro', 'segundo', 'terceiro'])->map(fn ($e) => $this->short($user, ending: $e));
        $small = Plan::factory()->create(['name' => 'Menor', 'max_custom_links' => 1]);
        $urls = app(ShortUrls::class);
        $this->assertSame('Dos seus 3 finais personalizados de link curto, só o mais antigo continua abrindo. Os outros ficam pausados.', $urls->customsAfter($user->account, $small));
        $this->assertNull($urls->customsAfter($user->account, $user->account->plan));
        $this->assertSame([$small->id => $urls->customsAfter($user->account, $small)], array_intersect_key($urls->customsByPlan($user->account), [$small->id => true]));

        $user->account->update(['plan_id' => $small->id]);
        $this->visit('primeiro')->assertRedirect();
        $this->visit('segundo')->assertNotFound()->assertInertia(fn ($p) => $p->where('reason', 'paused'));
        $this->actingAs($user->fresh())->get(route('links.index'))->assertInertia(fn ($p) => $p->where('links.data.0.situation', 'paused')->where('links.data.2.situation', 'active'));

        // Excluiu o mais antigo: o seguinte volta a abrir.
        $urls->delete($links[0]);
        $this->visit('segundo')->assertRedirect();
        $this->visit('terceiro')->assertNotFound();
    }

    // ---------------------------------------------------------------- pessoas e conta

    public function test_a_deleted_user_leaves_the_links_and_a_deleted_account_takes_them(): void
    {
        $admin = $this->customer();
        $sender = User::factory()->create(['role' => 'sender', 'account_id' => $admin->account_id]);
        $link = $this->short($sender, 'https://exemplo.com.br/zz', 'da-conta');
        $this->actingAs($admin)->delete(route('settings.users.destroy', $sender))->assertSessionHasNoErrors();
        $this->visit($link)->assertRedirect();
        $this->assertNull($link->fresh()->user_id);

        $this->actingAs(User::factory()->superadmin()->create())->delete(route('superadmin.accounts.destroy', $admin->account))->assertSessionHas('success');
        $this->assertSame([0, 0], [ShortUrl::count(), ShortUrlRecord::count()]);
        $this->visit('da-conta')->assertNotFound();
        $this->assertSame([null], DB::table('retired_short_codes')->pluck('account_id')->all(), 'fora do alcance de todos');
        $this->refused(fn () => $this->short($this->customer(), ending: 'da-conta'), 'ending', ShortUrls::TAKEN);
        $this->assertStringNotContainsString('da-conta', ActivityLog::all()->toJson());
    }

    public function test_the_month_of_a_record_is_the_one_of_brasilia(): void
    {
        Carbon::setTestNow('2027-01-01 01:00:00'); // 22h do dia 31 em Brasília
        $this->short($this->customer());
        $this->assertSame('2026-12-01', ShortUrlRecord::sole()->month->toDateString());
        $this->assertSame('2026-12-01', UsageBilling::monthOf(now()));
    }
}

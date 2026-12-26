<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\ShortUrl;
use App\Models\ShortUrlRecord;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FeatureManager;
use App\Services\Links\ShortUrls;
use App\Services\Links\WebRisk;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesShortLinks;
use Tests\TestCase;

/** Proteção do domínio curto: a conferência dos destinos no Google Web Risk e o bloqueio pela equipe. */
class ShortUrlSafetyTest extends TestCase
{
    use MakesShortLinks;

    protected const KEY = 'chave-de-teste-do-web-risk-sem-valor-0001';

    /** @var list<string> os endereços perguntados ao Google */
    protected array $asked = [];

    /** O que o Google aponta como perigoso agora, e se ele responde. */
    protected array $dangerous = ['golpe.com.br'];

    protected int $status = 200;

    /** O que acontece no app enquanto o Google responde sobre o endereço. */
    protected ?\Closure $meanwhile = null;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->linksOn();
        Carbon::setTestNow('2026-12-10 15:00:00');
        $plan = Plan::factory()->create(['max_short_links_month' => null, 'max_custom_links' => null]);
        $this->user = User::factory()->create(['role' => 'admin', 'account_id' => Account::factory()->create(['plan_id' => $plan->id, 'name' => 'Loja da Ana'])->id]);
        Http::preventStrayRequests();
        Http::fake(['webrisk.googleapis.com/*' => function (HttpRequest $r) {
            parse_str((string) preg_replace('/threatTypes=[A-Z_]+&/', '', (string) parse_url($r->url(), PHP_URL_QUERY)), $q);
            $this->asked[] = $q['uri'];
            $this->meanwhile && ($this->meanwhile)($q['uri']);
            $this->assertSame([self::KEY], $r->header('X-Goog-Api-Key'));
            $this->assertStringNotContainsString(self::KEY, $r->url(), 'a chave vai no cabeçalho, fora dos registros do caminho');

            return $this->status !== 200 ? Http::response(['error' => ['code' => $this->status]], $this->status)
                : Http::response(in_array(parse_url($q['uri'], PHP_URL_HOST), $this->dangerous, true) ? ['threat' => ['threatTypes' => ['SOCIAL_ENGINEERING'], 'expireTime' => '2026-12-10T16:00:00Z']] : []);
        }]);
    }

    protected function google(bool $on = true): void
    {
        Integration::updateOrCreate(['type' => WebRisk::TYPE], ['active' => $on, 'credentials' => ['api_key' => self::KEY]]);
    }

    protected function check(): void
    {
        $this->artisan('links:check')->assertSuccessful();
    }

    // ---------------------------------------------------------------- Google Web Risk

    public function test_a_dangerous_destination_is_refused_and_only_the_start_of_the_address_goes_to_google(): void
    {
        $this->google();
        $link = $this->short($this->user, 'https://www.exemplo.com.br/caminho?cpf=52998224725#parte');
        $this->assertNotNull($link->checked_at);
        $this->assertSame(['https://www.exemplo.com.br/caminho'], $this->asked);

        $this->actingAs($this->user)->post(route('links.store'), ['url' => 'https://golpe.com.br/x'])->assertSessionHasErrors(['url' => 'O Google aponta este endereço como perigoso, por golpe ou vírus. Ele não pode virar um link curto.']);
        $custom = $this->short($this->user, ending: 'minha-loja');
        $this->put(route('links.update', $custom), ['url' => 'https://golpe.com.br/x'])->assertSessionHasErrors('url');
        $this->assertSame(['https://www.exemplo.com.br/pagina', 2, 2], [$custom->fresh()->url, ShortUrl::count(), ShortUrlRecord::count()], 'o recusado não gasta o limite');
    }

    /** Desligada, fora do ar ou recusando a chave, ela nunca impede a criação: o link é conferido depois. */
    public function test_without_an_answer_the_link_is_created_and_checked_later(): void
    {
        $this->assertNull($this->short($this->user)->checked_at, 'desligada');
        $this->assertSame([], $this->asked);
        $this->google(false);
        $this->short($this->user);
        $this->check();
        $this->assertSame([], $this->asked);

        Log::spy();
        $this->google();
        $this->status = 503;
        $late = $this->short($this->user, 'https://golpe.com.br/segredo-no-caminho');
        $this->assertNull($late->checked_at);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $m, array $c = []) => ! str_contains(json_encode([$m, $c]), 'segredo') && ! str_contains(json_encode($c), self::KEY));
        $this->visit($late)->assertRedirect();

        $this->status = 200;
        $this->check();
        $this->visit($late)->assertStatus(410)->assertInertia(fn ($p) => $p->component('ShortLink')->where('reason', 'blocked'));
        $this->assertSame([ShortUrl::GOOGLE, 1], [$late->fresh()->blocked_reason, ShortUrl::whereNotNull('blocked_at')->count()]);
        $this->assertSame(0, ShortUrl::whereNull('checked_at')->count(), 'os que nasceram sem conferência também');
        // Avisos no sino: ao administrador da conta e à equipe, uma vez.
        $this->check();
        $this->assertSame(1, UserNotification::where('type', 'account.link_blocked')->where('user_id', $this->user->id)->count());
        $this->assertSame('O Google aponta golpe.com.br como perigoso, por golpe ou vírus, e o link não abre mais. Se for engano, fale com o suporte.',
            collect($this->actingAs($this->user)->getJson(route('notifications.feed'))->json('data') ?? $this->getJson(route('notifications.feed'))->json('items'))->firstWhere('type', 'account.link_blocked')['body']);
    }

    public function test_every_link_is_checked_again_after_seven_days_and_so_is_the_domain(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->google();
        $link = $this->short($this->user, 'https://virou-golpe.com.br/');
        $this->asked = [];
        $this->check();
        $this->assertSame(['https://ods.li/'], $this->asked, 'só o próprio domínio: o link foi conferido agora');

        Carbon::setTestNow(now()->addDays(7)->addMinute());
        $this->dangerous = ['virou-golpe.com.br', 'ods.li'];
        $this->check();
        $this->visit($link)->assertStatus(410);
        $this->assertSame(['blocked', 'domain'], UserNotification::where('user_id', $sa->id)->where('type', 'platform.short_links')->get()->map(fn ($n) => $n->data['problem'])->sort()->values()->all());
        $this->actingAs($sa)->getJson(route('notifications.feed'))->assertOk();
        // Bloqueado, não é mais conferido; e a conta vê a situação na lista.
        $this->asked = [];
        $this->check();
        $this->assertSame(['https://ods.li/'], $this->asked);
        $this->actingAs($this->user)->get(route('links.index'))->assertInertia(fn ($p) => $p->where('links.data.0.situation', 'blocked'));
    }

    /** A resposta vale para o endereço perguntado: o destino trocado e o link excluído enquanto ela vinha não são bloqueados. */
    public function test_an_answer_about_the_old_destination_does_not_touch_the_new_one(): void
    {
        $sa = User::factory()->superadmin()->create();
        $changed = $this->short($this->user, 'https://golpe.com.br/antigo', 'trocado-agora');
        $gone = $this->short($this->user, 'https://golpe.com.br/outro', 'excluido-agora');
        $this->google();
        $this->meanwhile = fn (string $uri) => match ($uri) {
            'https://golpe.com.br/antigo' => app(ShortUrls::class)->retarget(ShortUrl::withoutGlobalScopes()->find($changed->id), 'https://www.exemplo.com.br/novo'),
            'https://golpe.com.br/outro' => app(ShortUrls::class)->delete(ShortUrl::withoutGlobalScopes()->find($gone->id)),
            default => null,
        };
        $this->artisan('links:check')->expectsOutputToContain('0 bloqueado(s)')->assertSuccessful();
        $this->assertSame([null, 'https://www.exemplo.com.br/novo'], [$changed->fresh()->blocked_at, $changed->fresh()->url]);
        $this->assertSame(0, UserNotification::whereIn('user_id', [$sa->id, $this->user->id])->whereIn('type', ['account.link_blocked', 'platform.short_links'])->count());
        $this->visit($changed)->assertRedirect('https://www.exemplo.com.br/novo');
        $this->assertSame($this->user->account_id, (int) DB::table('retired_short_codes')->value('account_id'), 'o excluído pela própria conta continua dela');
    }

    /** Duas contas escolhem o mesmo final: a que o cria e exclui enquanto a outra espera o Google continua dona dele, e a outra não gasta nada. */
    public function test_an_ending_used_and_deleted_meanwhile_does_not_pass_to_another_account(): void
    {
        $this->google();
        $other = User::factory()->create(['role' => 'admin', 'account_id' => Account::factory()->create(['plan_id' => $this->user->account->plan_id])->id]);
        $this->meanwhile = fn (string $uri) => $uri === 'https://www.outra-loja.com.br/' ? app(ShortUrls::class)->delete($this->short($this->user, ending: 'promocao-de-natal')) : null;
        $this->actingAs($other)->post(route('links.store'), ['url' => 'https://www.outra-loja.com.br/', 'ending' => 'promocao-de-natal'])->assertSessionHasErrors(['ending' => ShortUrls::TAKEN]);
        $this->visit('promocao-de-natal')->assertNotFound();
        $this->assertSame([0, 0], [ShortUrl::withoutGlobalScopes()->count(), ShortUrlRecord::where('account_id', $other->account_id)->count()]);
        // A própria conta o retoma.
        $this->meanwhile = null;
        $this->short($this->user, ending: 'promocao-de-natal');
        $this->assertSame(0, DB::table('retired_short_codes')->count());
    }

    /** Fora do ar, a rotina não insiste: para depois de 5 perguntas sem resposta. */
    public function test_the_routine_stops_when_google_is_silent(): void
    {
        foreach (range(1, 8) as $i) {
            $this->short($this->user);
        }
        $this->google();
        $this->status = 500;
        $this->check();
        $this->assertCount(6, $this->asked, 'o domínio e 5 links');
        $this->status = 200;
        $this->check();
        $this->assertSame(0, ShortUrl::whereNull('checked_at')->count());
    }

    public function test_the_integration_is_off_by_default_and_tested_with_the_marked_page(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.web_risk.active', false)->where('envFallback.web_risk', false));
        $save = fn (array $data) => $this->put(route('superadmin.integrations.update', 'web_risk'), $data);
        $save(['active' => true])->assertSessionHasErrors(['credentials.api_key' => 'Informe a chave da API antes de ligar a integração.']);
        $save(['credentials' => ['api_key' => 'sk-ant-errada']])->assertSessionHasErrors(['credentials.api_key' => 'Cole a chave da API inteira, como o Google Cloud mostra.']);
        $save(['active' => true, 'credentials' => ['api_key' => self::KEY]])->assertSessionHasNoErrors();
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.web_risk.active', true)->where('integrations.web_risk.credentials.api_key', '••••'.substr(self::KEY, -4)));
        $this->assertStringNotContainsString(self::KEY, ActivityLog::all()->toJson());

        $test = fn () => $this->post(route('superadmin.integrations.test', 'web_risk'));
        $this->dangerous = ['testsafebrowsing.appspot.com'];
        $test()->assertSessionHas('success', fn ($m) => str_contains($m, 'apontou a página de teste'));
        $this->assertSame([WebRisk::MARKED], $this->asked);
        foreach ([400 => 'não reconheceu a chave', 403 => 'recusou a chave', 429 => 'excesso de consultas', 500 => 'erro 500'] as $status => $message) {
            $this->status = $status;
            $test()->assertSessionHas('error', fn ($m) => str_contains($m, $message));
        }
    }

    // ---------------------------------------------------------------- equipe

    /** Bloquear e excluir no mesmo instante, em qualquer ordem: o código de um link bloqueado não volta para ninguém, nem o destino dele muda. */
    public function test_blocking_and_deleting_at_the_same_time_never_frees_the_code(): void
    {
        $urls = app(ShortUrls::class);
        $now = fn (ShortUrl $link) => ShortUrl::withoutGlobalScopes()->find($link->id);
        [$first, $second, $third] = array_map(fn (string $ending) => $this->short($this->user, ending: $ending), ['bloqueado-antes', 'excluido-antes', 'trocado-depois']);

        $urls->block($now($first), ShortUrl::TEAM);
        $urls->delete($first); // a tela do cliente ainda o via ativo
        $seen = $now($second);
        $urls->delete($second);
        $urls->block($seen, ShortUrl::TEAM); // a da equipe ainda o via na lista
        $this->assertSame([null, null], DB::table('retired_short_codes')->pluck('account_id')->all());
        foreach (['bloqueado-antes', 'excluido-antes'] as $ending) {
            $this->actingAs($this->user)->post(route('links.store'), ['url' => 'https://www.exemplo.com.br/', 'ending' => $ending])->assertSessionHasErrors(['ending' => ShortUrls::TAKEN]);
        }

        $urls->block($now($third), ShortUrl::TEAM);
        try {
            $urls->retarget($third, 'https://www.exemplo.com.br/novo');
            $this->fail('o destino de um link bloqueado não muda');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('bloqueado', $e->getMessage());
        }
        $this->assertSame('https://www.exemplo.com.br/pagina', $third->fresh()->url);
    }

    public function test_the_team_finds_blocks_and_unblocks_a_link(): void
    {
        $sa = User::factory()->superadmin()->create();
        $link = $this->short($this->user, 'https://exemplo.com.br/denunciado', 'denunciado');
        $this->actingAs($sa);
        $list = fn (array $query = []) => $this->get(route('superadmin.short-links.index', $query))->assertOk();
        foreach (['https://ods.li/denunciado', 'denunciado', 'exemplo.com.br', 'loja da ana'] as $q) {
            $list(['q' => $q])->assertInertia(fn ($p) => $p->component('Superadmin/Customers/Index')->where('tab', 'links')->has('links.data', 1)->where('links.data.0.account.name', 'Loja da Ana'));
        }

        $this->post(route('superadmin.short-links.block', $link), ['blocked' => true])->assertSessionHas('success');
        $this->visit($link)->assertStatus(410);
        $list(['view' => 'blocked'])->assertInertia(fn ($p) => $p->has('links.data', 1)->where('links.data.0.blocked_by', 'team')->where('counts.blocked', 1));
        $log = ActivityLog::where('action', 'short_link_blocked')->sole();
        $this->assertSame([$sa->id, 'ods.li/denunciado, pela equipe', ['destino' => 'exemplo.com.br']], [$log->user_id, $log->description, $log->changes]);
        // O administrador da conta fica sabendo, com o motivo certo (Termos de uso, 7.4 e 17.2).
        $notice = UserNotification::where('type', 'account.link_blocked')->where('user_id', $this->user->id)->sole();
        $this->assertSame('A nossa equipe o bloqueou, por denúncia ou por ir contra os Termos de uso, e ele não abre mais. Se for engano, fale com o suporte.', NotificationCatalog::present($notice)['body']);

        // A conta vê, não muda o destino, e o final bloqueado não volta nem para ela.
        $this->actingAs($this->user)->put(route('links.update', $link), ['url' => 'https://outro.com.br'])->assertSessionHasErrors(['url' => 'Este link está bloqueado e não muda mais. Exclua-o e crie outro.']);
        $this->actingAs($sa)->post(route('superadmin.short-links.block', $link), ['blocked' => false]);
        $this->visit($link)->assertRedirect('https://exemplo.com.br/denunciado');
        // Bloqueado de novo, a conta é avisada de novo; o segundo clique não muda nada.
        $notice->forceFill(['read_at' => now()])->save();
        $this->post(route('superadmin.short-links.block', $link), ['blocked' => true]);
        $this->post(route('superadmin.short-links.block', $link), ['blocked' => true]);
        $this->assertSame([2, 2], [UserNotification::where('type', 'account.link_blocked')->where('user_id', $this->user->id)->count(), ActivityLog::where('action', 'short_link_blocked')->count()]);
        app(ShortUrls::class)->delete($link->fresh());
        $this->expectException(ValidationException::class);
        $this->short($this->user, ending: 'denunciado');
    }

    /** A denúncia que chega depois de o link ser excluído ainda acha a conta que o tinha. */
    public function test_a_deleted_link_still_shows_who_had_it(): void
    {
        $sa = User::factory()->superadmin()->create();
        app(ShortUrls::class)->delete($this->short($this->user, ending: 'sumiu'));
        $this->actingAs($sa)->get(route('superadmin.short-links.index', ['q' => 'https://ods.li/Sumiu']))
            ->assertInertia(fn ($p) => $p->has('links.data', 0)->where('retired', ['label' => 'ods.li/sumiu', 'at' => '10/12/2026', 'account' => ['id' => $this->user->account_id, 'name' => 'Loja da Ana']]));
        $this->get(route('superadmin.short-links.index', ['q' => 'nunca-existiu']))->assertInertia(fn ($p) => $p->where('retired', null));
    }

    public function test_only_who_has_the_accounts_module_gets_there(): void
    {
        $link = $this->short($this->user);
        $sa = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.accounts', 'scope' => 'user', 'scope_id' => $sa->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->actingAs($sa)->get(route('superadmin.short-links.index'))->assertForbidden();
        $this->post(route('superadmin.short-links.block', $link), ['blocked' => true])->assertForbidden();
        $this->actingAs($this->user)->get(route('superadmin.short-links.index'))->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\FeatureManager;
use App\Services\Host\CliGateway;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Superadmin › CLI (docs/modulos/cli.md): quem abre a página, o ingresso que o app assina para o serviço do host e o que o
 * serviço confere e avisa. O serviço e o agente têm os próprios testes (scripts/cli/tests).
 */
class CliTest extends TestCase
{
    protected const KEY = 'chave-do-instalador-com-mais-de-32-caracteres';

    protected string $file;

    protected User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = (string) tempnam(sys_get_temp_dir(), 'cli');
        $this->app->bind(CliGateway::class, fn () => new CliGateway($this->file));
        $this->install();
        $this->me = $this->member(['superadmin.cli']);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    protected function install(int $version = CliGateway::VERSION, string $key = self::KEY): void
    {
        file_put_contents($this->file, json_encode(['key' => $key, 'version' => $version]));
    }

    protected function member(array $modules): User
    {
        $user = User::factory()->superadmin()->create();
        foreach (array_keys(TeamController::MODULES) as $key) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => in_array($key, $modules, true)]);
        }
        app(FeatureManager::class)->flush();

        return $user;
    }

    /** Como depois do login: a sessão do navegador guarda quem é, e o cookie leva sempre a mesma. */
    protected function enter(User $user): static
    {
        $this->actingAs($user)->withSession([Auth::guard('web')->getName() => $user->id]);

        return $this->withCookie(config('session.cookie'), session()->getId());
    }

    /** @return array{user: int, session: string, id: string, until: int} o conteúdo do ingresso, com a assinatura conferida */
    protected function ticket(): array
    {
        [$kind, $payload, $signature] = explode('.', $this->post(route('superadmin.cli.ticket'))->assertOk()->json('ticket'));
        $this->assertSame('ticket', $kind);
        $this->assertSame(hash_hmac('sha256', "ticket.{$payload}", self::KEY), $signature);
        // Cabe no Sec-WebSocket-Protocol, que só aceita estes caracteres.
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $payload);

        return json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    }

    /** O pedido do serviço do host, assinado como o gateway.py assina. */
    protected function service(string $event, array $body = [], ?int $at = null, ?string $code = null, string $key = self::KEY): TestResponse
    {
        $text = json_encode(['event' => $event] + $body);
        $stamp = ($at ?? time()).'.'.($code ?? bin2hex(random_bytes(16)));

        return $this->call('POST', '/api/cli', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_ODSIGN_CLI' => $stamp.'.'.hash_hmac('sha256', "event.{$stamp}.{$text}", $key)], $text);
    }

    public function test_the_module_is_born_off_and_only_its_members_open_the_page(): void
    {
        $this->assertFalse(Feature::where('key', 'superadmin.cli')->value('default_enabled'));
        // Sem ajuste próprio, o Superadmin tem os outros módulos e não este.
        $this->enter(User::factory()->superadmin()->create());
        $this->assertTrue(feature('superadmin.system'));
        $this->get(route('superadmin.cli'))->assertForbidden();
        $this->post(route('superadmin.cli.ticket'))->assertForbidden();
        $this->enter(User::factory()->create(['role' => 'admin']));
        $this->get(route('superadmin.cli'))->assertForbidden();
        $this->post(route('superadmin.cli.ticket'))->assertForbidden();
        $this->enter($this->me)->get(route('superadmin.cli'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Cli')->where('state', 'ready')->where('path', '/superadmin/cli/servidor')->where('version', CliGateway::VERSION));
    }

    public function test_the_page_only_runs_the_scripts_of_the_app(): void
    {
        $page = $this->enter($this->me)->get(route('superadmin.cli'));
        $policy = (string) $page->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]{40})' 'wasm-unsafe-eval';/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $nonce);
        // Todo script solto do HTML leva o nonce (o JSON da página não é executado).
        preg_match_all('/<script(?![^>]*application\/json)[^>]*>/', $page->getContent(), $scripts);
        $this->assertNotEmpty($scripts[0]);
        foreach ($scripts[0] as $script) {
            $this->assertStringContainsString("nonce=\"{$nonce[1]}\"", $script);
        }
        foreach (["default-src 'none'", "connect-src 'self' ws://".parse_url(config('app.url'), PHP_URL_HOST), "frame-ancestors 'none'", "base-uri 'none'"] as $rule) {
            $this->assertStringContainsString($rule, $policy);
        }
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertSame('DENY', $page->headers->get('X-Frame-Options'));
        // Uma visita do Inertia ficaria com a política da página anterior: o navegador recarrega o endereço.
        $this->get(route('superadmin.cli'), ['X-Inertia' => 'true', 'X-Inertia-Version' => ''])->assertStatus(409)->assertHeader('X-Inertia-Location', route('superadmin.cli'));
        // As outras páginas seguem sem ela.
        $this->assertNull($this->get(route('superadmin.dashboard'))->headers->get('Content-Security-Policy'));
    }

    public function test_the_page_says_what_is_missing_on_the_server(): void
    {
        $this->enter($this->me);
        $state = fn () => $this->get(route('superadmin.cli'))->viewData('page')['props']['state'];
        $this->install(version: CliGateway::VERSION + 1);
        $this->assertSame('outdated', $state());
        $this->install(key: 'curta');
        $this->assertSame('missing', $state());
        unlink($this->file);
        $this->assertSame('missing', $state());
        $this->post(route('superadmin.cli.ticket'))->assertStatus(409);
        $this->service('check', ['user' => $this->me->id])->assertForbidden();
        $this->install();
        config(['hosting.mode' => 'shared']);
        $this->assertSame('shared', $state());
        $this->post(route('superadmin.cli.ticket'))->assertStatus(409);
    }

    public function test_the_ticket_says_who_it_is_for_a_minute_without_the_session_id(): void
    {
        $this->enter($this->me);
        $ticket = $this->ticket();
        $this->assertSame($this->me->id, $ticket['user']);
        $this->assertEqualsWithDelta(time() + 60, $ticket['until'], 2);
        $this->assertStringNotContainsString(session()->getId(), json_encode($ticket));
        $this->assertNotSame($ticket['id'], $this->ticket()['id']);
        for ($i = 0; $i < 28; $i++) {
            $this->post(route('superadmin.cli.ticket'))->assertOk();
        }
        $this->post(route('superadmin.cli.ticket'))->assertStatus(429);
    }

    public function test_the_service_is_only_heard_with_the_signature_and_once(): void
    {
        $body = ['user' => $this->me->id, 'data' => ['again' => false]];
        $this->service('opened', $body, key: 'outra-chave-com-mais-de-trinta-e-dois-caracteres')->assertForbidden();
        $this->service('opened', $body, at: time() - 300)->assertForbidden();
        $this->service('opened', $body, code: 'curto')->assertForbidden();
        $this->postJson('/api/cli', ['event' => 'opened'] + $body)->assertForbidden();
        $this->assertFalse(ActivityLog::where('action', 'cli_opened')->exists());
        // O serviço repete o aviso que ficou sem resposta: o mesmo código não entra duas vezes.
        $code = bin2hex(random_bytes(16));
        $this->service('opened', $body, code: $code)->assertOk();
        $this->service('opened', $body, code: $code)->assertStatus(409);
        $this->assertSame(1, ActivityLog::where('action', 'cli_opened')->count());
        $this->service('outro', $body)->assertStatus(422);
        $this->service('opened', ['user' => 999999])->assertStatus(422);
    }

    public function test_who_lost_the_access_cannot_stay_in_the_terminal(): void
    {
        $this->enter($this->me);
        $check = fn (?array $ticket = null) => $this->service('check', ['user' => $this->me->id, 'session' => ($ticket ?? $this->session)['session']])->assertOk()->json('ok');
        $this->session = $this->ticket();
        $this->assertTrue($check());
        $this->assertFalse($check(['session' => 'inventada']));
        $this->assertFalse($this->service('check', ['user' => User::factory()->superadmin()->create()->id, 'session' => $this->session['session']])->json('ok'), 'a sessão é de outra pessoa');

        // Sem o módulo.
        $override = FeatureOverride::where(['scope_id' => $this->me->id, 'feature_key' => 'superadmin.cli'])->first();
        $override->update(['enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->assertFalse($check());
        $override->update(['enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->assertTrue($check());

        // Fora da equipe, bloqueada, sem as duas etapas obrigatórias ou no "acessar como".
        foreach (['is_superadmin' => false, 'status' => 'blocked'] as $field => $value) {
            $before = $this->me->$field;
            $this->me->forceFill([$field => $value])->saveQuietly();
            $this->assertFalse($check(), $field);
            $this->me->forceFill([$field => $before])->saveQuietly();
        }
        config(['auth.two_factor.superadmin' => true]);
        $this->assertFalse($check());
        config(['auth.two_factor.superadmin' => false]);
        $this->assertTrue($check());
        session()->put('impersonator_id', $this->me->id);
        session()->save();
        $this->assertFalse($check());
        session()->forget('impersonator_id');
        session()->save();
        $this->assertTrue($check());

        // Saiu do ODSign neste navegador.
        $this->post(route('logout'));
        $this->assertFalse($check());
    }

    /** @var array<string, mixed> */
    protected array $session = [];

    public function test_who_came_in_is_in_the_activities_and_in_the_bell_of_the_others(): void
    {
        $other = $this->member(['superadmin.system']);
        $this->me->update(['name' => 'Rita Root']);
        ActivityLog::query()->delete();
        $about = ['user' => $this->me->id];
        $this->service('denied', $about + ['data' => ['left' => 4]])->assertOk();
        $this->service('opened', $about + ['data' => ['again' => false]])->assertOk();
        $this->service('opened', $about + ['data' => ['again' => true]])->assertOk();
        $this->service('closed', $about + ['data' => ['reason' => 'asked', 'seconds' => 7800]])->assertOk();
        $this->service('closed', $about + ['data' => ['reason' => 'expired', 'seconds' => 30]])->assertOk();
        $this->service('blocked', $about + ['data' => ['left' => 0]])->assertOk();

        $logs = ActivityLog::orderBy('id')->get();
        $this->assertSame(['cli_denied', 'cli_opened', 'cli_opened', 'cli_closed', 'cli_expired', 'cli_blocked'], $logs->pluck('action')->all());
        $this->assertSame([$this->me->id], $logs->pluck('user_id')->unique()->values()->all());
        $this->assertSame(['203.0.113.9'], $logs->pluck('ip')->unique()->values()->all());
        $this->assertSame([['tentativas_que_sobram' => 4], null, ['terminais' => 'os que já estavam abertos'], ['tempo' => '2 h 10 min'], ['tempo' => '1 min', 'motivo' => 'ninguém voltou aos terminais'], null], $logs->pluck('changes')->all());

        $events = fn (User $u) => UserNotification::where('user_id', $u->id)->where('type', 'platform.security')->pluck('data')->pluck('event')->filter(fn ($e) => str_starts_with($e, 'cli'))->sort()->values()->all();
        $this->assertSame(['cli', 'cli_blocked'], $events($other), 'quem cuida do sistema sabe');
        $this->assertSame([], $events($this->me), 'sem o módulo Sistema, nada');
        FeatureOverride::where(['scope_id' => $this->me->id, 'feature_key' => 'superadmin.system'])->update(['enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->service('opened', $about)->assertOk();
        $this->service('blocked', $about)->assertOk();
        $this->assertSame(['cli_blocked'], $events($this->me), 'quem entrou não é avisado da própria entrada');
        $notice = $this->actingAs($other)->getJson(route('notifications.feed'))->json();
        $this->assertStringContainsString(route('superadmin.activity', absolute: false), json_encode($notice, JSON_UNESCAPED_SLASHES));
    }

    public function test_the_password_of_the_server_never_passes_through_the_app(): void
    {
        // A senha e o que se digita vão do navegador ao serviço do host. Nenhuma rota do app os recebe.
        $code = file_get_contents(app_path('Services/Host/CliGateway.php')).file_get_contents(app_path('Http/Controllers/Superadmin/CliController.php'));
        $this->assertStringNotContainsStringIgnoringCase("'password'", $code);
        $this->enter($this->me);
        $this->post(route('superadmin.cli.ticket'), ['password' => 'segredo'])->assertOk();
        $this->assertStringNotContainsString('segredo', json_encode(ActivityLog::all()).json_encode(Cache::getStore()));
    }
}

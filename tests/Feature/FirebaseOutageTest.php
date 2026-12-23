<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Firebase\FirebaseMirror;
use App\Services\Firebase\FirebaseSessions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesFirebase;
use Tests\TestCase;

/** O Google fora do ar por instantes não encerra a sessão de ninguém, no site nem nos apps. */
class FirebaseOutageTest extends TestCase
{
    use FakesFirebase;

    /** Como o endereço das chaves responde: null (normal), timeout, 503, html ou vazio. */
    protected ?string $keys = null;

    /** @var array{0: int, 1: array<string, mixed>}|null resposta da renovação do aparelho; null é a normal */
    protected ?array $refresh = null;

    protected int $asked = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeFirebase();
        // As respostas do FakesFirebase valem, mas as chaves e a renovação passam antes por aqui.
        $stubs = (fn () => $this->stubCallbacks)->call(Http::getFacadeRoot());
        (function (): void {
            $this->stubCallbacks = collect();
        })->call(Http::getFacadeRoot());
        Http::fake(function (Request $r) use ($stubs) {
            if (in_array($r->url(), [IdTokens::FIREBASE_KEYS, IdTokens::FIREBASE_SESSION_KEYS], true)) {
                $this->asked++;
                if ($this->keys) {
                    return match ($this->keys) {
                        'timeout' => throw new ConnectionException('cURL error 28: Operation timed out'),
                        '503' => Http::response('', 503),
                        'html' => Http::response('<html>erro</html>', 200),
                        'vazio' => Http::response('{}', 200),
                    };
                }
            }
            if ($this->refresh && str_starts_with($r->url(), 'https://securetoken.googleapis.com/')) {
                return Http::response($this->refresh[1], $this->refresh[0]);
            }

            return $stubs->map(fn ($stub) => $stub($r, []))->first(fn ($answer) => $answer !== null);
        });
    }

    protected function person(string $feature): User
    {
        $user = User::factory()->create(['password' => 'segredo123', 'role' => 'admin', 'phone_verified_at' => now()]);
        $this->artisan('firebase:import-users', ['--user' => $user->id])->assertSuccessful();
        app(FirebaseMirror::class)->turn(true);
        FeatureOverride::create(['feature_key' => $feature, 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => true]);
        app(FeatureManager::class)->flush();

        return $user->fresh();
    }

    /** Entra no site e devolve o cookie do Firebase, com as chaves do Google já vencidas no cache. */
    protected function signedInAnHourAgo(User $user): string
    {
        $cookie = $this->post(route('login'), ['email' => $user->email, 'password' => 'segredo123', 'remember' => true])->assertRedirect()->getCookie(FirebaseSessions::COOKIE)->getValue();
        $this->withCookie(FirebaseSessions::COOKIE, $cookie)->get(route('home'))->assertOk();
        $this->expireKeys();

        return $cookie;
    }

    protected function expireKeys(bool $kept = true): void
    {
        foreach ([IdTokens::FIREBASE_KEYS, IdTokens::FIREBASE_SESSION_KEYS] as $url) {
            Cache::forget('id-tokens:jwks:'.md5($url));
            Cache::forget('id-tokens:jwks:'.md5($url).':asked');
            if (! $kept) {
                Cache::forget('id-tokens:jwks:'.md5($url).':kept');
            }
        }
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function outages(): array
    {
        return ['não responde' => ['timeout', true], '503' => ['503', true], 'página de erro' => ['html', true], 'resposta vazia' => ['vazio', true], 'sem nenhuma chave guardada' => ['timeout', false]];
    }

    #[DataProvider('outages')]
    public function test_people_stay_signed_in_and_keep_what_they_were_saving(string $mode, bool $kept): void
    {
        $user = $this->person('auth.firebase.web');
        $cookie = $this->signedInAnHourAgo($user);
        $this->expireKeys($kept);
        $this->keys = $mode;

        $this->withCookie(FirebaseSessions::COOKIE, $cookie)->get(route('home'))->assertOk();
        $this->withCookie(FirebaseSessions::COOKIE, $cookie)->post(route('envelopes.store'), ['files' => [$this->fixturePdf()]])->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, Envelope::withoutGlobalScopes()->count());
    }

    public function test_requests_do_not_wait_for_google_one_by_one(): void
    {
        $cookie = $this->signedInAnHourAgo($this->person('auth.firebase.web'));
        $this->keys = 'timeout';
        $this->asked = 0;

        foreach (range(1, 5) as $i) {
            $this->withCookie(FirebaseSessions::COOKIE, $cookie)->get(route('home'))->assertOk();
        }
        $this->assertSame(1, $this->asked);

        // Um minuto depois ele responde, e as chaves novas valem.
        $this->keys = null;
        $this->travel(61)->seconds();
        $this->withCookie(FirebaseSessions::COOKIE, $cookie)->get(route('home'))->assertOk();
        $this->assertSame(2, $this->asked);
    }

    public function test_a_cookie_of_someone_else_still_ends_the_session(): void
    {
        $this->signedInAnHourAgo($this->person('auth.firebase.web'));
        $this->keys = 'timeout';

        $this->withCookie(FirebaseSessions::COOKIE, 'a.b.c')->get(route('home'))->assertRedirect(route('login', ['aviso' => 'expirou']));
        $this->assertGuest();
    }

    public function test_the_app_stays_signed_in(): void
    {
        $user = $this->person('auth.firebase.apps');
        $capable = [FirebaseDeviceSessions::CAPABLE => 'firebase'];
        $login = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'segredo123', 'device' => ['platform' => 'android', 'app_version' => '1.4.0']], $capable)->assertOk();
        $me = fn () => $this->getJson(route('mobile.me'), ['Authorization' => 'Bearer '.$login->json('token'), FirebaseDeviceSessions::TOKEN => $login->json('firebase.id_token')] + $capable);
        $me()->assertOk();

        foreach ([true, false] as $kept) {
            $this->expireKeys($kept);
            $this->keys = '503';
            $me()->assertOk();
        }
    }

    /** @return array<string, array{0: int, 1: string, 2: int}> */
    public static function renewals(): array
    {
        return [
            'limite de pedidos' => [429, 'RESOURCE_EXHAUSTED', 503],
            'chave da API recusada' => [400, 'API key not valid. Please pass a valid API key.', 503],
            'sessão cortada' => [400, 'TOKEN_EXPIRED', 401],
            'usuário desativado' => [400, 'USER_DISABLED', 401],
        ];
    }

    #[DataProvider('renewals')]
    public function test_only_the_end_of_the_session_signs_the_device_out(int $status, string $message, int $expected): void
    {
        $user = $this->person('auth.firebase.apps');
        $capable = [FirebaseDeviceSessions::CAPABLE => 'firebase'];
        $login = $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'segredo123', 'device' => ['platform' => 'ios', 'app_version' => '1.5.0']], $capable)->assertOk();
        $this->refresh = [$status, ['error' => ['code' => $status, 'message' => $message]]];

        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => $login->json('firebase.refresh_token')], ['Authorization' => 'Bearer '.$login->json('token')] + $capable)
            ->assertStatus($expected);
    }
}

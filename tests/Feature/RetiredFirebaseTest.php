<?php

namespace Tests\Feature;

use App\Http\Middleware\RetiredFirebaseSession;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Auth\IdTokens;
use App\Services\Auth\UserSessions;
use App\Services\Push\FcmClient;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\OpensBrowsers;
use Tests\TestCase;

/**
 * A saída do Firebase Authentication (docs/integracoes/firebase-auth.md): quem estava conectado por ele continua, sem entrar
 * de novo, no site (RetiredFirebaseSession) e nos apps publicados, e as cópias saem de lá só com o comando confirmado.
 */
class RetiredFirebaseTest extends TestCase
{
    use OpensBrowsers;

    protected const PROJECT = 'odsign-teste';

    protected const TWO_WEEKS = 1209600;

    protected string $key;

    /** O Google não responde pelas chaves públicas. */
    protected bool $googleDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->databaseSessions();
        Http::preventStrayRequests();
        Cache::flush();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->key = $pem;
        openssl_x509_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'teste'], $key), null, $key, 1), $certificate);
        Http::fake([IdTokens::FIREBASE_SESSION_KEYS => fn () => $this->googleDown ? Http::response([], 503) : Http::response(['sess' => $certificate])]);
        config(['mobile.fcm.service_account' => json_encode(['project_id' => self::PROJECT, 'client_email' => 'push@'.self::PROJECT.'.iam.gserviceaccount.com', 'private_key' => $this->key])]);
    }

    /** O cookie que o Firebase dava: 14 dias com o "Manter conectado"; um dia, sem ele. */
    protected function cookie(User $user, int $seconds = self::TWO_WEEKS, array $claims = []): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://session.firebase.google.com/'.self::PROJECT, 'aud' => self::PROJECT, 'sub' => 'ods-'.$user->id,
            'auth_time' => now()->getTimestamp(), 'iat' => time(), 'exp' => time() + $seconds,
        ], $this->key, 'RS256', 'sess');
    }

    /** O navegador passa a trazer o cookie do Firebase, cifrado como o app o gravava. */
    protected function carries(string $browser, string $cookie): void
    {
        $this->putCookie($browser, RetiredFirebaseSession::COOKIE, $cookie);
    }

    protected function holds(string $browser): bool
    {
        return $this->hasCookie($browser, RetiredFirebaseSession::COOKIE);
    }

    public function test_who_had_keep_me_signed_in_stays_signed_in_without_the_password(): void
    {
        $user = User::factory()->create();
        $this->carries('casa', $this->cookie($user));

        $this->assertSignedIn('casa', 'a sessão do ODSign tinha terminado, e o cookie a reabre');
        $this->assertFalse($this->holds('casa'), 'o cookie do Firebase sai do navegador');
        DB::table('sessions')->delete();
        $this->assertSignedIn('casa', 'o "Manter conectado" passa a ser o do ODSign');
    }

    public function test_an_open_session_changes_over_on_the_next_page(): void
    {
        $user = User::factory()->create(['password' => 'segredo123', 'remember_token' => null]);
        $this->signIn('casa', $user, 'segredo123', remember: false);
        $this->carries('casa', $this->cookie($user));

        $this->assertSignedIn('casa');
        $this->assertFalse($this->holds('casa'));
        DB::table('sessions')->delete();
        $this->assertSignedIn('casa');
    }

    public function test_without_keep_me_signed_in_only_the_session_goes_on(): void
    {
        $user = User::factory()->create();
        $this->carries('casa', $this->cookie($user, 86400));

        $this->assertSignedIn('casa');
        DB::table('sessions')->delete();
        $this->assertSignedOut('casa');
    }

    public function test_changing_the_password_in_the_first_visit_keeps_that_browser(): void
    {
        $user = User::factory()->create(['password' => 'segredo123']);
        $this->signIn('casa', $user, 'segredo123', remember: false);
        $this->carries('casa', $this->cookie($user));

        $this->browser('casa', 'PUT', route('settings.password.update'), ['current_password' => 'segredo123', 'password' => 'nova12345', 'password_confirmation' => 'nova12345'])->assertSessionHasNoErrors();
        DB::table('sessions')->delete();
        $this->assertSignedIn('casa');
    }

    public function test_signing_out_in_the_first_visit_really_signs_out(): void
    {
        $user = User::factory()->create();
        $this->carries('casa', $this->cookie($user));
        $this->browser('casa', 'POST', route('logout'));

        $this->assertSignedOut('casa');
    }

    #[TestWith(['cut'], 'sessões encerradas depois')]
    #[TestWith(['blocked'], 'usuário bloqueado')]
    #[TestWith(['expired'], 'vencido')]
    #[TestWith(['other-project'], 'de outro projeto')]
    #[TestWith(['stranger'], 'de um usuário que não é cópia do ODSign')]
    #[TestWith(['forged'], 'assinado por outra chave')]
    public function test_a_cookie_that_is_not_valid_opens_nothing(string $case): void
    {
        $user = User::factory()->create();
        $cookie = $this->cookie($user, claims: match ($case) {
            'expired' => ['iat' => time() - 7200, 'exp' => time() - 3600],
            'other-project' => ['iss' => 'https://session.firebase.google.com/outro', 'aud' => 'outro'],
            'stranger' => ['sub' => 'aBcD1234efGh5678'],
            'cut' => ['auth_time' => now()->subHour()->getTimestamp()],
            default => [],
        });
        match ($case) {
            'cut' => app(UserSessions::class)->end($user),
            'blocked' => $user->update(['status' => 'blocked']),
            default => null,
        };
        $this->carries('casa', $case === 'forged' ? substr($cookie, 0, -20).strrev(substr($cookie, -20)) : $cookie);

        $this->assertSignedOut('casa');
        $this->assertFalse($this->holds('casa'));
    }

    public function test_a_cookie_that_is_not_valid_does_not_end_the_session_of_the_site(): void
    {
        [$user, $other] = User::factory()->count(2)->create(['password' => 'segredo123']);
        $this->signIn('casa', $user, 'segredo123');
        $this->carries('casa', 'lixo');
        $this->assertSignedIn('casa');
        // Nem o de outra pessoa troca quem está conectado.
        $this->carries('casa', $this->cookie($other));
        $this->browser('casa', 'GET', route('home'))->assertInertia(fn ($p) => $p->where('auth.user.id', $user->id));
        $this->assertFalse($this->holds('casa'));
    }

    public function test_without_the_google_keys_the_change_waits_for_the_next_page(): void
    {
        $user = User::factory()->create();
        $this->carries('casa', $this->cookie($user));
        $this->googleDown = true;
        $this->assertSignedOut('casa');
        $this->assertTrue($this->holds('casa'));

        $this->googleDown = false;
        $this->travel(2)->minutes();
        $this->assertSignedIn('casa');
    }

    public function test_acting_as_a_customer_keeps_the_cookie_of_the_superadmin_for_later(): void
    {
        $admin = User::factory()->superadmin()->create();
        $customer = User::factory()->create();
        $this->actingAs($customer)->withSession(['impersonator_id' => $admin->id, 'impersonation_started_at' => now()->toIso8601String()])
            ->withCookie(RetiredFirebaseSession::COOKIE, $this->cookie($admin))
            ->get(route('home'))->assertOk()->assertCookieMissing(RetiredFirebaseSession::COOKIE);
        $this->assertAuthenticatedAs($customer);
    }

    public function test_the_published_apps_go_on_with_the_device_token_alone(): void
    {
        $user = User::factory()->create(['password' => 'segredo123']);
        [$token, $plain] = ApiToken::issue($user, 'App do celular (iPhone)', 'device');
        $token->forceFill(['firebase_uid' => 'ods-'.$user->id])->saveQuietly();
        $app = ['Authorization' => "Bearer {$plain}", 'X-ODSign-Session' => 'firebase'];

        // Com o ID token vencido, com ele e sem ele, o aparelho continua conectado, e o app esquece a sessão do Firebase.
        foreach ([$app, $app + ['X-Firebase-Token' => 'vencido']] as $headers) {
            $this->getJson(route('mobile.me'), $headers)->assertOk()->assertJsonPath('data.firebase_session', 'off');
        }
        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => 'rt'], $app)->assertOk()->assertExactJson(['status' => 'legacy']);
        $this->postJson(route('mobile.auth.firebase.session'), [], $app)->assertConflict()->assertJsonPath('code', 'unavailable');
        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => 'rt'], ['Authorization' => 'Bearer outro'])->assertUnauthorized();
        $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => 'segredo123', 'device' => ['platform' => 'ios']], ['X-ODSign-Session' => 'firebase'])
            ->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonMissingPath('firebase');
    }

    public function test_the_copies_leave_firebase_only_when_confirmed(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['firebase_uid' => 'ods-'.$user->id])->saveQuietly();
        Http::fake([
            FcmClient::TOKEN_URI => Http::response(['access_token' => 'acesso']),
            'identitytoolkit.googleapis.com/v1/projects/'.self::PROJECT.'/accounts:batchGet*' => fn (Request $r) => str_contains($r->url(), 'nextPageToken')
                ? Http::response(['users' => [['localId' => 'ods-999']]])
                : Http::response(['users' => [['localId' => 'ods-'.$user->id], ['localId' => 'aBcD1234']], 'nextPageToken' => 'p2']),
            'identitytoolkit.googleapis.com/v1/projects/'.self::PROJECT.'/accounts:batchDelete' => Http::response([]),
        ]);
        $deleted = fn () => Http::recorded(fn (Request $r) => str_ends_with($r->url(), 'accounts:batchDelete'))->map(fn ($pair) => $pair[0]['localIds'])->values()->all();

        $this->artisan('firebase:purge')->expectsOutputToContain('2 cópias no Firebase')->assertSuccessful();
        $this->assertSame([], $deleted());
        $this->assertNotNull($user->fresh()->firebase_uid);

        $this->artisan('firebase:purge', ['--confirm' => true])->expectsOutputToContain('2 cópias excluídas do Firebase.')->assertSuccessful();
        $this->assertSame([['ods-'.$user->id, 'ods-999']], $deleted(), 'só as do ODSign');
        $this->assertNull($user->fresh()->firebase_uid);
    }
}

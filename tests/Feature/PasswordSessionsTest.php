<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Auth\PasswordLinks;
use App\Services\Auth\UserSessions;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Firebase\FirebaseSessions;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesFirebase;
use Tests\Concerns\OpensBrowsers;
use Tests\TestCase;

/**
 * Toda troca de senha encerra as outras sessões da pessoa (App\Services\Auth\UserSessions): os outros navegadores,
 * inclusive com o "Manter conectado", e os aparelhos dos apps. Quem trocou continua onde está, e os tokens pessoais da API
 * seguem valendo. Conferido com e sem a sessão do Firebase, no site e nos apps.
 */
class PasswordSessionsTest extends TestCase
{
    use FakesFirebase, OpensBrowsers;

    protected const OLD = 'senha-antiga';

    protected const NEW = 'senha-nova';

    protected function setUp(): void
    {
        parent::setUp();
        $this->databaseSessions();
        $this->fakeFirebase();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /** @return array<string, array{bool}> */
    public static function firebase(): array
    {
        return ['sem o Firebase' => [false], 'com o Firebase' => [true]];
    }

    protected function person(bool $firebase, array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['password' => self::OLD]);

        return $firebase ? $this->onFirebase($user) : $user;
    }

    /** Entra pelo app: o token do aparelho e, com o Firebase, a sessão dele. */
    protected function app(User $user, string $password = self::OLD, string $platform = 'ios'): TestResponse
    {
        return $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => $password, 'device' => ['platform' => $platform]], [FirebaseDeviceSessions::CAPABLE => 'firebase']);
    }

    /** @return array<string, string> cabeçalhos do aparelho, como o app manda */
    protected function device(TestResponse $signedIn, ?string $idToken = null): array
    {
        return array_filter([
            'Authorization' => 'Bearer '.$signedIn->json('token'),
            FirebaseDeviceSessions::CAPABLE => 'firebase',
            FirebaseDeviceSessions::TOKEN => $idToken ?? $signedIn->json('firebase.id_token'),
        ]);
    }

    protected function changePassword(string $browser): TestResponse
    {
        return $this->browser($browser, 'PUT', route('settings.password.update'), ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
    }

    #[DataProvider('firebase')]
    public function test_changing_the_password_on_the_site_keeps_only_that_browser(bool $firebase): void
    {
        $user = $this->person($firebase);
        $other = $this->person($firebase);
        $this->signIn('casa', $user, self::OLD)->assertRedirect(route('home'));
        $this->signIn('trabalho', $user, self::OLD)->assertRedirect(route('home'));
        $this->signIn('colega', $other, self::OLD)->assertRedirect(route('home'));
        $iphone = $this->app($user)->assertOk();
        $android = $this->app($user, platform: 'android')->assertOk();
        [, $api] = ApiToken::issue($user, 'ERP');
        $this->assertSame($firebase, $iphone->json('firebase') !== null);
        $this->travel(5)->minutes();

        $this->changePassword('casa')->assertSessionHasNoErrors();
        $message = session('success');

        $this->assertSignedIn('casa', 'o navegador da troca continua dentro');
        $this->assertSignedOut('trabalho');
        $this->assertSignedIn('colega', 'as sessões de outra pessoa não mudam');
        foreach ([$iphone, $android] as $phone) {
            $this->getJson(route('mobile.me'), $this->device($phone))->assertUnauthorized();
        }
        $this->assertSame(2, ActivityLog::where('target_type', 'ApiToken')->where('action', 'deleted')->where('user_id', $user->id)->count(), 'cada aparelho desconectado fica no log');
        $this->getJson('/api/v1/account', ['Authorization' => "Bearer {$api}"])->assertOk();

        // O "Manter conectado" segue só no navegador da troca: a sessão do ODSign termina e ele volta sem a senha.
        DB::table('sessions')->delete();
        $this->assertSignedIn('casa', 'o "Manter conectado" continua');
        $this->assertSignedOut('trabalho');
        $this->assertSame('Senha alterada. Os outros navegadores e aparelhos precisam entrar de novo.', $message);
    }

    #[DataProvider('firebase')]
    public function test_resetting_the_password_by_the_link_ends_every_session(bool $firebase): void
    {
        $user = $this->person($firebase);
        $this->signIn('casa', $user, self::OLD);
        $phone = $this->app($user)->assertOk();
        $this->travel(5)->minutes();

        $this->browser('outro', 'POST', route('password.update'), ['token' => Password::broker()->createToken($user), 'email' => $user->email, 'password' => self::NEW, 'password_confirmation' => self::NEW])
            ->assertRedirect(route('login'));

        $this->assertSignedOut('casa');
        $this->getJson(route('mobile.me'), $this->device($phone))->assertUnauthorized();
        $this->signIn('outro', $user, self::OLD)->assertSessionHasErrors('email');
        $this->signIn('outro', $user, self::NEW)->assertRedirect(route('home'));
        $this->assertSignedIn('outro');
    }

    #[DataProvider('firebase')]
    public function test_the_link_to_create_a_password_keeps_the_browser_of_who_is_signed_in(bool $firebase): void
    {
        $user = $this->person($firebase, ['last_login_at' => now()]);
        $this->signIn('casa', $user, self::OLD);
        $this->signIn('trabalho', $user, self::OLD);
        $this->travel(5)->minutes();

        // "Não sabe a senha atual?": o link chega por e-mail e abre no navegador em que a pessoa já está.
        $created = $this->browser('casa', 'POST', PasswordLinks::url($user), ['password' => self::NEW, 'password_confirmation' => self::NEW])->assertSessionHasNoErrors();
        $this->assertSignedIn('casa');
        $this->assertSignedOut('trabalho');
        $created->assertRedirect(route('settings.security'));

        // Aberto noutro navegador, sem ninguém conectado, encerra todas.
        $this->travel(5)->minutes();
        $this->browser('celular', 'POST', PasswordLinks::url($user->fresh()), ['password' => 'outra-senha', 'password_confirmation' => 'outra-senha'])
            ->assertRedirect(route('login', ['email' => $user->email]));
        $this->assertSignedOut('casa');
        $this->assertSignedOut('celular');
    }

    #[DataProvider('firebase')]
    public function test_changing_the_password_in_the_app_keeps_only_that_device(bool $firebase): void
    {
        $user = $this->person($firebase);
        $this->signIn('casa', $user, self::OLD);
        $mine = $this->app($user)->assertOk();
        $other = $this->app($user, platform: 'android')->assertOk();
        $this->travel(5)->minutes();

        $changed = $this->putJson(route('mobile.profile.password'), ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW], $this->device($mine))
            ->assertOk();

        // Com o Firebase, a resposta traz a sessão nova do aparelho, que o app guarda no lugar da anterior.
        $this->assertSame($firebase, $changed->json('firebase') !== null);
        $this->getJson(route('mobile.me'), $this->device($mine, $changed->json('firebase.id_token')))->assertOk()
            ->assertJsonPath('data.firebase_session', $firebase ? 'active' : 'off');
        if ($firebase) {
            $this->getJson(route('mobile.me'), $this->device($mine))->assertUnauthorized()->assertJsonPath('code', 'firebase_session');
        }
        $this->getJson(route('mobile.me'), $this->device($other))->assertUnauthorized();
        $this->assertSignedOut('casa');
        $changed->assertJsonPath('message', 'Senha alterada. Os outros navegadores e aparelhos precisam entrar de novo.');
    }

    #[DataProvider('firebase')]
    public function test_a_forgotten_password_in_the_app_ends_the_other_sessions_and_signs_in(bool $firebase): void
    {
        $user = $this->person($firebase);
        $this->signIn('casa', $user, self::OLD);
        $other = $this->app($user)->assertOk();
        $this->travel(5)->minutes();
        $this->postJson(route('mobile.auth.password.code'), ['email' => $user->email])->assertOk();
        $code = (string) Mail::sent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo($user->email) && $m->code !== null)->last()?->code;

        $signedIn = $this->postJson(route('mobile.auth.password.reset'), ['email' => $user->email, 'code' => $code, 'password' => self::NEW, 'device' => ['platform' => 'ios']], [FirebaseDeviceSessions::CAPABLE => 'firebase'])
            ->assertOk()->assertJsonPath('status', 'signed_in');

        $this->getJson(route('mobile.me'), $this->device($signedIn))->assertOk();
        $this->getJson(route('mobile.me'), $this->device($other))->assertUnauthorized();
        $this->assertSignedOut('casa');
    }

    public function test_when_firebase_does_not_answer_the_browser_and_the_device_still_stay(): void
    {
        $user = $this->person(true);
        $this->signIn('casa', $user, self::OLD);
        $this->signIn('trabalho', $user, self::OLD);
        $this->travel(5)->minutes();
        $this->firebaseDown = true;

        $this->changePassword('casa')->assertSessionHasNoErrors();

        $this->assertSignedIn('casa');
        $this->assertSignedOut('trabalho');
        DB::table('sessions')->delete();
        $this->assertSignedIn('casa', 'o "Manter conectado" passa a ser o do ODSign');
        $this->assertSignedOut('trabalho');

        // No app, o token do aparelho volta a valer sozinho, até o app ligar a sessão de novo.
        $this->firebaseDown = false;
        $phone = $this->app($user->fresh(), self::NEW)->assertOk();
        $this->travel(5)->minutes();
        $this->firebaseDown = true;
        $this->putJson(route('mobile.profile.password'), ['current_password' => self::NEW, 'password' => 'outra-senha', 'password_confirmation' => 'outra-senha'], $this->device($phone))
            ->assertOk()->assertJsonMissingPath('firebase');
        $this->getJson(route('mobile.me'), $this->device($phone))->assertOk()->assertJsonPath('data.firebase_session', 'available');
        $this->postJson(route('mobile.auth.firebase.refresh'), ['refresh_token' => $phone->json('firebase.refresh_token')], $this->device($phone))->assertOk()->assertJsonPath('status', 'legacy');
    }

    public function test_the_session_that_stays_keeps_its_length_and_ignores_a_clock_behind(): void
    {
        $user = $this->person(true);
        $this->signIn('longa', $user, self::OLD, remember: true);
        $this->signIn('curta', $user, self::OLD, remember: false);
        $phone = $this->app($user)->assertOk();
        $this->firebaseClock = -20;
        $length = fn () => collect(Http::recorded(fn (Request $r) => str_ends_with($r->url(), ':createSessionCookie')))->last()[0]['validDuration'];

        $this->travel(5)->minutes();
        $this->changePassword('longa')->assertSessionHasNoErrors();
        $this->assertSame('1209600', $length());
        $this->assertSignedIn('longa');
        $this->assertSignedOut('curta');

        $this->signIn('curta', $user, self::NEW, remember: false);
        $this->travel(5)->minutes();
        $this->browser('curta', 'PUT', route('settings.password.update'), ['current_password' => self::NEW, 'password' => self::OLD, 'password_confirmation' => self::OLD])->assertSessionHasNoErrors();
        $this->assertSame((string) FirebaseSessions::SHORT, $length());
        $this->assertSignedIn('curta');
        $this->assertSignedOut('longa');
        $this->getJson(route('mobile.me'), $this->device($phone))->assertUnauthorized();
    }

    #[DataProvider('firebase')]
    public function test_only_the_new_password_enters_from_the_moment_of_the_change(bool $firebase): void
    {
        $user = $this->person($firebase);
        $this->signIn('casa', $user, self::OLD);
        Queue::fake(); // a cópia do Firebase ainda não recebeu a troca

        $this->changePassword('casa')->assertSessionHasNoErrors();

        $this->signIn('outro', $user, self::OLD)->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
        $this->app($user, self::OLD)->assertUnprocessable();
        $this->signIn('outro', $user, self::NEW)->assertRedirect(route('home'));
        $this->app($user, self::NEW)->assertOk();
    }

    #[DataProvider('firebase')]
    public function test_the_service_ends_every_session_or_only_the_ones_of_the_site(bool $firebase): void
    {
        $user = $this->person($firebase);
        $this->signIn('casa', $user, self::OLD);
        $phone = $this->app($user)->assertOk();
        $this->travel(5)->minutes();

        // Só o site (bloqueio): o token do aparelho fica. A sessão do Firebase, quando há, é cortada junto.
        app(UserSessions::class)->end($user->fresh(), devices: false);
        $this->assertSignedOut('casa');
        $this->assertSame(1, ApiToken::where('user_id', $user->id)->where('kind', 'device')->count());
        $this->getJson(route('mobile.me'), $this->device($phone))->assertStatus($firebase ? 401 : 200);

        app(UserSessions::class)->end($user->fresh());
        $this->assertSame(0, ApiToken::where('user_id', $user->id)->where('kind', 'device')->count());
        $this->getJson(route('mobile.me'), $this->device($phone))->assertUnauthorized();
    }

    public function test_nobody_changes_the_password_while_accessing_as_the_person(): void
    {
        $user = $this->person(false);
        $this->actingAs($user)->withSession(['impersonator_id' => User::factory()->superadmin()->create()->id])
            ->put(route('settings.password.update'), ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertForbidden();

        $this->assertTrue(password_verify(self::OLD, $user->fresh()->password));
    }
}

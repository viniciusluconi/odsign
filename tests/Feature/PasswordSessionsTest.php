<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Auth\PasswordLinks;
use App\Services\Auth\UserSessions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\OpensBrowsers;
use Tests\TestCase;

/**
 * Toda troca de senha encerra as outras sessões da pessoa (App\Services\Auth\UserSessions): os outros navegadores,
 * inclusive com o "Manter conectado", e os aparelhos dos apps. Quem trocou continua onde está, e os tokens pessoais da API
 * seguem valendo, no site e nos apps.
 */
class PasswordSessionsTest extends TestCase
{
    use OpensBrowsers;

    protected const OLD = 'senha-antiga';

    protected const NEW = 'senha-nova';

    protected function setUp(): void
    {
        parent::setUp();
        $this->databaseSessions();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    protected function person(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['password' => self::OLD]);
    }

    /** Entra pelo app: o token do aparelho. */
    protected function app(User $user, string $password = self::OLD, string $platform = 'ios'): TestResponse
    {
        return $this->postJson(route('mobile.auth.login'), ['email' => $user->email, 'password' => $password, 'device' => ['platform' => $platform]]);
    }

    /** @return array<string, string> cabeçalhos do aparelho, como o app manda */
    protected function device(TestResponse $signedIn): array
    {
        return ['Authorization' => 'Bearer '.$signedIn->json('token')];
    }

    protected function changePassword(string $browser): TestResponse
    {
        return $this->browser($browser, 'PUT', route('settings.password.update'), ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW]);
    }

    public function test_changing_the_password_on_the_site_keeps_only_that_browser(): void
    {
        $user = $this->person();
        $other = $this->person();
        $this->signIn('casa', $user, self::OLD)->assertRedirect(route('home'));
        $this->signIn('trabalho', $user, self::OLD)->assertRedirect(route('home'));
        $this->signIn('colega', $other, self::OLD)->assertRedirect(route('home'));
        $iphone = $this->app($user)->assertOk();
        $android = $this->app($user, platform: 'android')->assertOk();
        [, $api] = ApiToken::issue($user, 'ERP');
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

    public function test_resetting_the_password_by_the_link_ends_every_session(): void
    {
        $user = $this->person();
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

    public function test_the_link_to_create_a_password_keeps_the_browser_of_who_is_signed_in(): void
    {
        $user = $this->person(['last_login_at' => now()]);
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

    public function test_changing_the_password_in_the_app_keeps_only_that_device(): void
    {
        $user = $this->person();
        $this->signIn('casa', $user, self::OLD);
        $mine = $this->app($user)->assertOk();
        $other = $this->app($user, platform: 'android')->assertOk();
        $this->travel(5)->minutes();

        $changed = $this->putJson(route('mobile.profile.password'), ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW], $this->device($mine))
            ->assertOk();

        $this->getJson(route('mobile.me'), $this->device($mine))->assertOk();
        $this->getJson(route('mobile.me'), $this->device($other))->assertUnauthorized();
        $this->assertSignedOut('casa');
        $changed->assertJsonPath('message', 'Senha alterada. Os outros navegadores e aparelhos precisam entrar de novo.');
    }

    public function test_a_forgotten_password_in_the_app_ends_the_other_sessions_and_signs_in(): void
    {
        $user = $this->person();
        $this->signIn('casa', $user, self::OLD);
        $other = $this->app($user)->assertOk();
        $this->travel(5)->minutes();
        $this->postJson(route('mobile.auth.password.code'), ['email' => $user->email])->assertOk();
        $code = (string) Mail::sent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo($user->email) && $m->code !== null)->last()?->code;

        $signedIn = $this->postJson(route('mobile.auth.password.reset'), ['email' => $user->email, 'code' => $code, 'password' => self::NEW, 'device' => ['platform' => 'ios']])
            ->assertOk()->assertJsonPath('status', 'signed_in');

        $this->getJson(route('mobile.me'), $this->device($signedIn))->assertOk();
        $this->getJson(route('mobile.me'), $this->device($other))->assertUnauthorized();
        $this->assertSignedOut('casa');
    }

    public function test_only_the_new_password_enters_from_the_moment_of_the_change(): void
    {
        $user = $this->person();
        $this->signIn('casa', $user, self::OLD);

        $this->changePassword('casa')->assertSessionHasNoErrors();

        $this->signIn('outro', $user, self::OLD)->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
        $this->app($user, self::OLD)->assertUnprocessable();
        $this->signIn('outro', $user, self::NEW)->assertRedirect(route('home'));
        $this->app($user, self::NEW)->assertOk();
    }

    public function test_the_service_ends_every_session_or_only_the_ones_of_the_site(): void
    {
        $user = $this->person();
        $this->signIn('casa', $user, self::OLD);
        $phone = $this->app($user)->assertOk();
        $this->travel(5)->minutes();

        // Só o site (bloqueio): o token do aparelho fica.
        app(UserSessions::class)->end($user->fresh(), devices: false);
        $this->assertSignedOut('casa');
        $this->assertSame(1, ApiToken::where('user_id', $user->id)->where('kind', 'device')->count());
        $this->getJson(route('mobile.me'), $this->device($phone))->assertOk();

        app(UserSessions::class)->end($user->fresh());
        $this->assertSame(0, ApiToken::where('user_id', $user->id)->where('kind', 'device')->count());
        $this->getJson(route('mobile.me'), $this->device($phone))->assertUnauthorized();
    }

    public function test_nobody_changes_the_password_while_accessing_as_the_person(): void
    {
        $user = $this->person();
        $this->actingAs($user)->withSession(['impersonator_id' => User::factory()->superadmin()->create()->id])
            ->put(route('settings.password.update'), ['current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertForbidden();

        $this->assertTrue(password_verify(self::OLD, $user->fresh()->password));
    }

    /** Sair é só deste navegador: o "Manter conectado" dos outros continua. */
    public function test_signing_out_ends_only_that_browser(): void
    {
        $user = $this->person();
        $this->signIn('casa', $user, self::OLD);
        $this->signIn('trabalho', $user, self::OLD);

        $this->browser('casa', 'POST', route('logout'));

        $this->assertSignedOut('casa');
        DB::table('sessions')->delete();
        $this->assertSignedOut('casa');
        $this->assertSignedIn('trabalho');
        $this->assertSame(1, ActivityLog::where('action', 'logout')->where('user_id', $user->id)->count());
    }
}

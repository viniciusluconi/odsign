<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappTemplate;
use App\Services\Auth\EmailChanges;
use App\Services\Auth\PasswordLinks;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Support\RecentPassword;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * O e-mail de login e o celular confirmado são os canais da recuperação de senha e do código por SMS. Em Meu perfil, trocar
 * pede a senha atual, o e-mail novo só vale depois do código enviado a ele, e nada disso vale no "acessar como". Em
 * Configurações › Usuários, ninguém troca os próprios, e o e-mail de outra pessoa só vale depois que ela confirma.
 */
class ProfileSecurityTest extends TestCase
{
    protected function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['email' => 'ana@empresa.com.br', 'password' => 'senha-atual', 'phone_verified_at' => now(), 'phone' => '5511987654321']);
    }

    protected function profile(User $u, array $data = []): array
    {
        return $data + ['name' => $u->name, 'timezone' => 'America/Sao_Paulo'];
    }

    /** Código enviado ao endereço novo. */
    protected function sentCode(string $to): string
    {
        $mail = Mail::sent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo($to))->last();
        $this->assertNotNull($mail, "nenhum e-mail para {$to}");

        return (string) $mail->code;
    }

    protected function requestChange(string $email, string $password = 'senha-atual')
    {
        return $this->post(route('settings.profile.email.request'), ['email' => $email, 'current_password' => $password]);
    }

    public function test_profile_signature_and_security_are_separate_pages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Perfil: dados pessoais, celular e comunicações; a assinatura e as formas de entrar ficam nas páginas próprias.
        $this->get(route('settings.profile'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Profile')
            ->has('profile')->has('phone')->has('ads')->missing('signature')->missing('logins'));
        $this->get(route('settings.signature'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Signature')
            ->where('name', $user->name)->where('signature', null));
        $this->get(route('settings.security'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Security')
            ->where('email', $user->email)->where('impersonating', false)->has('logins'));
    }

    public function test_changing_the_email_asks_the_password_and_only_applies_after_the_code(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u)->withSession([RecentPassword::KEY => time()]);

        // A senha é pedida sempre, mesmo confirmada há pouco.
        $this->post(route('settings.profile.email.request'), ['email' => 'nova@empresa.com.br'])->assertSessionHasErrors('current_password');
        $this->requestChange('nova@empresa.com.br', 'errada')->assertSessionHasErrors('current_password');
        $this->requestChange('Ana@Empresa.com.br')->assertSessionHasErrors('email');
        $this->assertNull($u->fresh()->pending_email);

        $this->requestChange('nova@empresa.com.br')->assertSessionHasNoErrors()->assertSessionHas('success');
        $fresh = $u->fresh();
        $this->assertSame('ana@empresa.com.br', $fresh->email, 'o login continua no e-mail atual até a confirmação');
        $this->assertSame('nova@empresa.com.br', $fresh->pending_email);
        Mail::assertNotQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('ana@empresa.com.br'));
        Mail::assertNotSent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('ana@empresa.com.br'));
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('emailChange.pending', 'nova@empresa.com.br'));

        $code = $this->sentCode('nova@empresa.com.br');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->post(route('settings.profile.email.confirm'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->post(route('settings.profile.email.confirm'), ['code' => $code])->assertSessionHasNoErrors()->assertSessionHas('success');
        $fresh = $u->fresh();
        $this->assertSame('nova@empresa.com.br', $fresh->email);
        $this->assertNull($fresh->pending_email);
        $this->assertNotNull($fresh->email_verified_at, 'o endereço novo entra confirmado');
        $this->assertTrue(ActivityLog::where('action', 'email_changed')->where('target_id', $u->id)->exists());

        // Uso único.
        $this->post(route('settings.profile.email.confirm'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_a_newer_request_invalidates_the_older_code_and_attempts_are_limited(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u)->requestChange('primeira@empresa.com.br')->assertSessionHasNoErrors();
        $first = $this->sentCode('primeira@empresa.com.br');
        $this->requestChange('segunda@empresa.com.br')->assertSessionHasErrors('email');
        $this->travel(EmailChanges::COOLDOWN + 1)->seconds();
        $this->requestChange('segunda@empresa.com.br')->assertSessionHasNoErrors();
        $second = $this->sentCode('segunda@empresa.com.br');
        if ($first !== $second) {
            $this->post(route('settings.profile.email.confirm'), ['code' => $first])->assertSessionHasErrors('code');
        }
        $wrong = $second === '000000' ? '111111' : '000000';
        for ($i = 1; $i < EmailChanges::MAX_ATTEMPTS - ($first !== $second ? 1 : 0); $i++) {
            $this->post(route('settings.profile.email.confirm'), ['code' => $wrong]);
        }
        $this->post(route('settings.profile.email.confirm'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->post(route('settings.profile.email.confirm'), ['code' => $second])->assertSessionHasErrors('code');
        $this->assertSame('ana@empresa.com.br', $u->fresh()->email, 'sem tentativas, nem o código certo vale');
    }

    public function test_the_code_expires_and_an_address_taken_meanwhile_is_not_applied(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u)->requestChange('nova@empresa.com.br')->assertSessionHasNoErrors();
        $code = $this->sentCode('nova@empresa.com.br');
        User::factory()->create(['email' => 'nova@empresa.com.br']);
        $this->post(route('settings.profile.email.confirm'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame('ana@empresa.com.br', $u->fresh()->email);
        $this->assertNull($u->fresh()->pending_email);

        $other = $this->user(['email' => 'bia@empresa.com.br', 'phone' => '5511912345678']);
        $this->actingAs($other)->requestChange('bia.nova@empresa.com.br')->assertSessionHasNoErrors();
        $late = $this->sentCode('bia.nova@empresa.com.br');
        $this->travel(EmailChanges::CODE_MINUTES + 1)->minutes();
        $this->post(route('settings.profile.email.confirm'), ['code' => $late])->assertSessionHasErrors('code');
        $this->assertSame('bia@empresa.com.br', $other->fresh()->email);
    }

    public function test_cancel_invalidates_the_code_and_the_profile_saves_name_and_timezone(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u)->requestChange('nova@empresa.com.br')->assertSessionHasNoErrors();
        $code = $this->sentCode('nova@empresa.com.br');
        $this->delete(route('settings.profile.email.cancel'))->assertSessionHas('success');
        $this->assertNull($u->fresh()->pending_email);
        $this->post(route('settings.profile.email.confirm'), ['code' => $code])->assertSessionHasErrors('code');

        // Salvar o perfil não mexe no e-mail.
        $this->put(route('settings.profile.update'), $this->profile($u, ['name' => 'Ana Souza', 'email' => 'outra@empresa.com.br']))->assertSessionHasNoErrors();
        $this->assertSame('Ana Souza', $u->fresh()->name);
        $this->assertSame('ana@empresa.com.br', $u->fresh()->email);
    }

    public function test_links_sent_before_the_code_still_work(): void
    {
        $u = $this->user();
        $u->forceFill(['pending_email' => 'antiga@empresa.com.br', 'pending_email_at' => now()])->save();
        $this->get(EmailChanges::url($u))->assertOk();
        $this->post(EmailChanges::url($u))->assertRedirect(route('login', ['aviso' => 'email']));
        $this->assertSame('antiga@empresa.com.br', $u->fresh()->email);
    }

    public function test_impersonation_cannot_change_email_or_phone(): void
    {
        Mail::fake();
        $u = $this->user();
        $sa = User::factory()->superadmin()->create();
        $as = fn () => $this->actingAs($u)->withSession(['impersonator_id' => $sa->id, RecentPassword::KEY => time()]);

        $as()->post(route('settings.profile.email.request'), ['email' => 'invasor@exemplo.com', 'current_password' => 'senha-atual'])->assertForbidden();
        $as()->post(route('settings.profile.email.confirm'), ['code' => '123456'])->assertForbidden();
        $this->assertNull($u->fresh()->pending_email);
        $as()->put(route('settings.profile.update'), $this->profile($u, ['name' => 'Ana Corrigida']))->assertSessionHasNoErrors();
        $this->assertSame('Ana Corrigida', $u->fresh()->name, 'o nome e o fuso seguem editáveis');
        $as()->delete(route('settings.profile.email.cancel'))->assertForbidden();
        $as()->put(route('settings.phone.update'), ['phone' => '(21) 99999-0000'])->assertForbidden();
        $as()->post(route('phone.send'), ['phone' => '(21) 99999-0000', 'current_password' => 'senha-atual'])->assertForbidden();
        $as()->post(route('phone.verify'), ['code' => '123456'])->assertForbidden();
        $this->assertSame('5511987654321', $u->fresh()->phone);
        Mail::assertNothingQueued();
    }

    /** Campos da gaveta Editar usuário, em Configurações › Usuários. */
    protected function userFields(User $u, array $data = []): array
    {
        return $data + ['name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'role' => $u->role, 'status' => $u->status];
    }

    public function test_the_users_screen_sends_the_own_email_and_phone_to_the_profile(): void
    {
        $u = $this->user();
        $this->actingAs($u);
        $save = fn (array $data) => $this->put(route('settings.users.update', $u), $this->userFields($u, $data + ['name' => 'Ana Souza']));

        $save(['email' => 'outra@empresa.com.br'])->assertSessionHasErrors(['email' => 'Troque o seu e-mail de login em Meu perfil.']);
        $save(['phone' => '(21) 99999-0000'])->assertSessionHasErrors(['phone' => 'Troque o seu celular em Meu perfil.']);
        $save(['phone' => ''])->assertSessionHasErrors('phone');
        $fresh = $u->fresh();
        $this->assertSame(['ana@empresa.com.br', '5511987654321', $u->name], [$fresh->email, $fresh->phone, $fresh->name], 'nada muda');
        $this->assertNotNull($fresh->phone_verified_at);

        // O mesmo e-mail e o mesmo celular, como a tela os mostra, não impedem salvar o resto.
        $save(['email' => ' Ana@Empresa.com.br ', 'phone' => '(11) 98765-4321'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Usuário atualizado.');
        $this->assertSame('Ana Souza', $u->fresh()->name);
        $this->assertNotNull($u->fresh()->phone_verified_at);
    }

    public function test_the_superadmin_changes_the_own_login_only_in_the_settings(): void
    {
        $sa = User::factory()->superadmin()->create(['email' => 'equipe@odsign.test', 'password' => 'senha-atual']);
        $save = fn (array $data) => $this->actingAs($sa)->put(route('superadmin.users.update', $sa), $this->userFields($sa, $data + ['account_id' => $sa->account_id]));

        foreach ([['email' => 'outro@odsign.test'], ['phone' => '(21) 99999-0000'], ['password' => 'nova-senha']] as $data) {
            $save($data)->assertSessionHas('error');
        }
        $this->assertSame('equipe@odsign.test', $sa->fresh()->email);
        $this->assertNull($sa->fresh()->phone);
        $this->assertTrue(auth()->guard()->getProvider()->validateCredentials($sa->fresh(), ['password' => 'senha-atual']));
        $save(['name' => 'Equipe ODSign'])->assertSessionHas('success');
        $this->assertSame('Equipe ODSign', $sa->fresh()->name);
    }

    public function test_impersonation_changes_no_email_or_phone_in_the_users_screen(): void
    {
        $u = $this->user();
        $colleague = $this->user(['email' => 'bia@empresa.com.br', 'phone' => '5511912345678', 'account_id' => $u->account_id]);
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($u)->withSession(['impersonator_id' => $sa->id]);

        foreach ([$u, $colleague] as $user) {
            $this->put(route('settings.users.update', $user), $this->userFields($user, ['email' => 'outra@empresa.com.br']))->assertForbidden();
            $this->put(route('settings.users.update', $user), $this->userFields($user, ['phone' => '(21) 99999-0000']))->assertForbidden();
            $this->assertSame([$user->email, $user->phone, null], [$user->fresh()->email, $user->fresh()->phone, $user->fresh()->pending_email]);
        }
        $this->put(route('settings.users.update', $colleague), $this->userFields($colleague, ['name' => 'Bia Corrigida']))->assertSessionHasNoErrors();
        $this->assertSame('Bia Corrigida', $colleague->fresh()->name);
        Mail::assertNothingSent();
    }

    public function test_the_email_of_another_user_only_changes_when_the_person_confirms_by_the_link(): void
    {
        $admin = User::factory()->create(['name' => 'Ana Admin']);
        $bruno = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'email' => 'bruno@empresa.test', 'last_login_at' => now()]);
        $save = fn (string $email, string $status = 'active') => $this->actingAs($admin)->put(route('settings.users.update', $bruno), $this->userFields($bruno, ['email' => $email, 'role' => 'viewer', 'status' => $status]));

        $save('bruno@novo.test', 'blocked')->assertSessionHasErrors(['email' => 'Usuário bloqueado não confirma o e-mail novo. Desbloqueie antes de trocar.']);
        $this->assertSame(['active', 'sender', null], [$bruno->fresh()->status, $bruno->fresh()->role, $bruno->fresh()->pending_email], 'nada muda');
        $save('bruno@novo.test')->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Usuário atualizado. Enviamos um link para bruno@novo.test: o e-mail de login muda quando a pessoa confirmar.');
        $this->assertSame(['bruno@empresa.test', 'viewer'], [$bruno->fresh()->email, $bruno->fresh()->role], 'o resto vale na hora');
        $save('outro@novo.test')->assertSessionHasErrors('email');
        $mail = Mail::sent(EnvelopeNotification::class)->sole();
        $this->assertTrue($mail->hasTo('bruno@novo.test'));
        $this->assertStringContainsString('Ana Admin, administrador da conta', implode(' ', $mail->lines));
        $this->actingAs($bruno->fresh())->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('emailChange.pending', null));

        // Abrir o link só mostra o endereço: quem troca é o botão, também sem ninguém conectado e uma vez só.
        auth()->logout();
        $link = (string) $mail->actionUrl;
        $this->get($link)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/ResetPassword')
            ->where('newEmail', true)->where('email', 'bruno@novo.test')->where('action', fn (string $action) => str_ends_with($link, $action)));
        $this->assertSame('bruno@empresa.test', $bruno->fresh()->email);
        $this->post($link)->assertRedirect(route('login', ['aviso' => 'email']));
        $this->assertSame('bruno@novo.test', $bruno->fresh()->email);
        $this->assertNotNull($bruno->fresh()->email_verified_at);
        $this->get($link)->assertRedirect(route('login', ['aviso' => 'email-invalido']));
        $this->post($link)->assertRedirect(route('login', ['aviso' => 'email-invalido']));
    }

    public function test_the_link_of_the_new_email_returns_to_the_profile_and_only_the_last_request_is_valid(): void
    {
        $admin = User::factory()->create();
        $bruno = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'email' => 'bruno@empresa.test', 'last_login_at' => now()]);
        $request = function (string $email) use ($admin, $bruno): string {
            $this->actingAs($admin)->put(route('settings.users.update', $bruno), $this->userFields($bruno, ['email' => $email]))->assertSessionHasNoErrors();

            return (string) Mail::sent(EnvelopeNotification::class)->last()->actionUrl;
        };
        $first = $request('primeiro@novo.test');
        $this->travel(2)->minutes();
        $second = $request('segundo@novo.test');

        // Conectada, a pessoa volta a Meu perfil.
        $this->actingAs($bruno->fresh())->post($first)->assertRedirect(route('settings.profile'))->assertSessionHas('error');
        $this->assertSame('bruno@empresa.test', $bruno->fresh()->email);
        $this->post($second)->assertRedirect(route('settings.profile'))->assertSessionHas('success');
        $this->assertSame('segundo@novo.test', $bruno->fresh()->email);
        $this->post($second.'0')->assertRedirect(route('settings.profile'))->assertSessionHas('error');
    }

    public function test_an_address_nobody_confirmed_is_never_taken_as_confirmed(): void
    {
        // Convite com o e-mail errado, que ninguém aceitou: é corrigido na hora, e quem confirma é o link do convite.
        $admin = User::factory()->create();
        $invited = User::factory()->role('sender')->unverified()->create(['account_id' => $admin->account_id, 'email' => 'errado@empresa.test']);
        $this->actingAs($admin)->put(route('settings.users.update', $invited), $this->userFields($invited, ['email' => 'certo@empresa.test']))
            ->assertSessionHas('success', 'Usuário atualizado. Enviamos o convite para certo@empresa.test; o link do anterior não vale mais.');
        $this->assertSame('certo@empresa.test', $invited->fresh()->email);
        $this->assertNull($invited->fresh()->email_verified_at);
        $this->assertFalse(PasswordLinks::valid($invited->fresh(), PasswordLinks::stamp($invited)), 'o convite do endereço errado deixa de valer');
        $this->post(PasswordLinks::url($invited->fresh()), ['password' => 'segredo1', 'password_confirmation' => 'segredo1'])->assertRedirect();
        $this->assertNotNull($invited->fresh()->email_verified_at);

        // Trocado pelo Superadmin: vale na hora, à espera da confirmação da pessoa.
        $u = $this->user();
        $this->actingAs(User::factory()->superadmin()->create())
            ->put(route('superadmin.users.update', $u), $this->userFields($u, ['email' => 'nova@empresa.com.br', 'account_id' => $u->account_id]))->assertSessionHas('success');
        $this->assertSame('nova@empresa.com.br', $u->fresh()->email);
        $this->assertNull($u->fresh()->email_verified_at);
        $this->assertNotNull($u->fresh()->phone_verified_at, 'o celular não mudou');
    }

    /** A janela da assinatura mostra o que foi recusado e continua aberta. */
    public function test_a_refused_signature_says_why(): void
    {
        $data = ['type' => 'draw', 'full_name' => 'Ana Souza', 'initials' => 'AS'];
        $this->actingAs(User::factory()->create())->post(route('settings.signature.save'), $data + ['signature' => 'data:image/png;base64,'.base64_encode('texto')])
            ->assertSessionHasErrors(['signature' => 'Não conseguimos ler a imagem da assinatura (até 3 MB). Tente de novo ou use outra.']);
    }

    public function test_changing_a_confirmed_phone_asks_the_password(): void
    {
        $this->whatsappReady();
        $u = $this->user();
        $this->actingAs($u)->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('changing', true)->where('passwordRequired', true));

        $this->post(route('phone.send'), ['phone' => '(21) 99876-5432'])->assertSessionHasErrors('current_password');
        $this->post(route('phone.send'), ['phone' => '(21) 99876-5432', 'current_password' => 'errada'])->assertSessionHasErrors('current_password');
        Http::assertNothingSent();
        $this->post(route('phone.send'), ['phone' => '(21) 99876-5432', 'current_password' => 'senha-atual'])->assertSessionHasNoErrors();
        Http::assertSentCount(1);
        // Confirmada há pouco: o reenvio e a tela não pedem a senha de novo.
        $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('passwordRequired', false));
    }

    public function test_first_phone_confirmation_and_unconfirmed_edit_do_not_ask_the_password(): void
    {
        $this->whatsappReady();
        $u = $this->user(['phone_verified_at' => null]);
        $this->actingAs($u)->post(route('phone.send'), ['phone' => '(11) 98765-4321'])->assertSessionHasNoErrors();
        Http::assertSentCount(1);
    }

    public function test_password_update_requires_the_current_one(): void
    {
        $u = $this->user();
        $this->actingAs($u)->put(route('settings.password.update'), ['current_password' => 'errada', 'password' => 'nova-senha', 'password_confirmation' => 'nova-senha'])->assertSessionHasErrors('current_password');
        $this->put(route('settings.password.update'), ['current_password' => 'senha-atual', 'password' => 'nova-senha', 'password_confirmation' => 'outra'])->assertSessionHasErrors('password');
        $this->put(route('settings.password.update'), ['current_password' => 'senha-atual', 'password' => 'nova-senha', 'password_confirmation' => 'nova-senha'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue(auth()->guard()->getProvider()->validateCredentials($u->fresh(), ['password' => 'nova-senha']));
    }

    public function test_phone_edit_without_code_channel(): void
    {
        $u = $this->user(['phone_verified_at' => null]);
        $this->actingAs($u)->put(route('settings.phone.update'), ['phone' => '(21) 99876-5432'])->assertSessionHasNoErrors();
        $this->assertSame('5521998765432', $u->fresh()->phone);
        $this->assertNull($u->fresh()->phone_verified_at, 'número editado sem código fica não confirmado');
    }

    /** WhatsApp da plataforma pronto para enviar o código de confirmação do celular (Meta simulada). */
    protected function whatsappReady(): void
    {
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TESTE']], 'contacts' => [['wa_id' => '5521998765432']]])]);
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TESTE', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => 'segredo', 'verify_token' => 'verifica', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $code = WhatsappTemplate::create(['meta_id' => '9001', 'name' => 'odsign_codigo', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação. Para sua segurança, não o compartilhe.'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Copiar código', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]],
        ]]);
        $built = TemplateBuilder::build(['name' => 'odsign_convite', 'language' => 'pt_BR'] + WhatsAppActions::recommended()['odsign_convite']);
        $invite = WhatsappTemplate::create(['meta_id' => '9002', 'name' => 'odsign_convite', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
        foreach (WhatsAppActions::ACTIONS as $key => $def) {
            $t = $def['category'] === 'AUTHENTICATION' ? $code : $invite;
            WhatsappAction::create(['action' => $key, 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, $def['variables']), 'options' => $key === 'phone_verification' ? ['required' => true] : null]);
        }
    }
}

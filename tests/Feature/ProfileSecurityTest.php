<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappTemplate;
use App\Services\Auth\EmailChanges;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Support\RecentPassword;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Meu perfil: o e-mail de login e o celular confirmado são os canais da recuperação de senha e do código por SMS. Trocar
 * pede a senha atual, o e-mail novo só vale depois do link enviado a ele, e nada disso vale no "acessar como".
 */
class ProfileSecurityTest extends TestCase
{
    protected function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['email' => 'ana@empresa.com.br', 'password' => 'senha-atual', 'phone_verified_at' => now(), 'phone' => '5511987654321']);
    }

    protected function profile(User $u, array $data = []): array
    {
        return $data + ['name' => $u->name, 'email' => $u->email, 'timezone' => 'America/Sao_Paulo'];
    }

    /** Link enviado ao endereço novo (o botão do e-mail). */
    protected function confirmationUrl(string $to): string
    {
        $mail = Mail::sent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo($to))->last();
        $this->assertNotNull($mail, "nenhum e-mail para {$to}");

        return (string) $mail->actionUrl;
    }

    public function test_profile_signature_and_security_are_separate_pages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Perfil: dados pessoais, celular e comunicações; a assinatura e as formas de entrar ficam nas páginas próprias.
        $this->get(route('settings.profile'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Profile')
            ->has('profile')->has('phone')->has('communications')->missing('signature')->missing('logins'));
        $this->get(route('settings.signature'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Signature')
            ->where('name', $user->name)->where('signature', null));
        $this->get(route('settings.security'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Security')
            ->where('email', $user->email)->where('impersonating', false)->has('logins'));
    }

    public function test_changing_the_email_asks_the_password_and_only_applies_after_the_link(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u);

        $this->put(route('settings.profile.update'), $this->profile($u, ['email' => 'nova@empresa.com.br']))->assertSessionHasErrors('current_password');
        $this->put(route('settings.profile.update'), $this->profile($u, ['email' => 'nova@empresa.com.br', 'current_password' => 'errada']))->assertSessionHasErrors('current_password');
        $this->assertNull($u->fresh()->pending_email);

        $this->put(route('settings.profile.update'), $this->profile($u, ['email' => 'nova@empresa.com.br', 'name' => 'Ana Souza', 'current_password' => 'senha-atual']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $fresh = $u->fresh();
        $this->assertSame('ana@empresa.com.br', $fresh->email, 'o login continua no e-mail atual até a confirmação');
        $this->assertSame('nova@empresa.com.br', $fresh->pending_email);
        $this->assertSame('Ana Souza', $fresh->name, 'nome e fuso salvam na hora');
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('ana@empresa.com.br') && ! str_contains(implode(' ', $m->lines), 'nova@empresa.com.br'));
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('emailChange.pending', 'nova@empresa.com.br')->where('emailChange.passwordFresh', true));

        $url = $this->confirmationUrl('nova@empresa.com.br');
        $this->get($url)->assertRedirect(route('settings.profile'))->assertSessionHas('success');
        $fresh = $u->fresh();
        $this->assertSame('nova@empresa.com.br', $fresh->email);
        $this->assertNull($fresh->pending_email);
        $this->assertTrue(ActivityLog::where('action', 'email_changed')->where('target_id', $u->id)->exists());

        // Uso único: o mesmo link não troca de novo.
        $this->get($url)->assertRedirect(route('settings.profile'))->assertSessionHas('error');
    }

    public function test_the_link_works_without_login_and_a_newer_request_invalidates_the_older_link(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u)->put(route('settings.profile.update'), $this->profile($u, ['email' => 'primeira@empresa.com.br', 'current_password' => 'senha-atual']))->assertSessionHasNoErrors();
        $first = $this->confirmationUrl('primeira@empresa.com.br');
        $this->travel(EmailChanges::COOLDOWN + 1)->seconds();
        $this->put(route('settings.profile.update'), $this->profile($u->fresh(), ['email' => 'segunda@empresa.com.br']))->assertSessionHasNoErrors();
        $second = $this->confirmationUrl('segunda@empresa.com.br');

        auth()->logout();
        $this->get($first)->assertRedirect(route('login', ['aviso' => 'email-invalido']));
        $this->assertSame('ana@empresa.com.br', $u->fresh()->email);
        $this->get($second)->assertRedirect(route('login', ['aviso' => 'email']));
        $this->assertSame('segunda@empresa.com.br', $u->fresh()->email);
    }

    public function test_the_link_expires_and_an_address_taken_meanwhile_is_not_applied(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u)->put(route('settings.profile.update'), $this->profile($u, ['email' => 'nova@empresa.com.br', 'current_password' => 'senha-atual']))->assertSessionHasNoErrors();
        $url = $this->confirmationUrl('nova@empresa.com.br');
        User::factory()->create(['email' => 'nova@empresa.com.br']);
        $this->get($url)->assertRedirect(route('settings.profile'))->assertSessionHas('error');
        $this->assertSame('ana@empresa.com.br', $u->fresh()->email);
        $this->assertNull($u->fresh()->pending_email);

        $other = $this->user(['email' => 'bia@empresa.com.br', 'phone' => '5511912345678']);
        $this->actingAs($other)->put(route('settings.profile.update'), $this->profile($other, ['email' => 'bia.nova@empresa.com.br', 'current_password' => 'senha-atual']))->assertSessionHasNoErrors();
        $late = $this->confirmationUrl('bia.nova@empresa.com.br');
        $this->travel(EmailChanges::HOURS + 1)->hours();
        $this->get($late)->assertRedirect(route('settings.profile'))->assertSessionHas('error');
        $this->assertSame('bia@empresa.com.br', $other->fresh()->email);
    }

    public function test_cancel_and_case_only_change(): void
    {
        Mail::fake();
        $u = $this->user();
        $this->actingAs($u)->put(route('settings.profile.update'), $this->profile($u, ['email' => 'nova@empresa.com.br', 'current_password' => 'senha-atual']))->assertSessionHasNoErrors();
        $url = $this->confirmationUrl('nova@empresa.com.br');
        $this->delete(route('settings.profile.email.cancel'))->assertSessionHas('success');
        $this->assertNull($u->fresh()->pending_email);
        $this->get($url)->assertSessionHas('error');

        // Só maiúsculas e minúsculas: a mesma caixa de entrada, sem senha nem link (o e-mail fica em minúsculas).
        $this->withSession([RecentPassword::KEY => 0])->put(route('settings.profile.update'), $this->profile($u, ['email' => 'Ana@Empresa.com.br']))->assertSessionHasNoErrors();
        $this->assertSame('ana@empresa.com.br', $u->fresh()->email);
        $this->assertNull($u->fresh()->pending_email);
    }

    public function test_impersonation_cannot_change_email_or_phone(): void
    {
        Mail::fake();
        $u = $this->user();
        $sa = User::factory()->superadmin()->create();
        $as = fn () => $this->actingAs($u)->withSession(['impersonator_id' => $sa->id, RecentPassword::KEY => time()]);

        $as()->put(route('settings.profile.update'), $this->profile($u, ['email' => 'invasor@exemplo.com']))->assertForbidden();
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

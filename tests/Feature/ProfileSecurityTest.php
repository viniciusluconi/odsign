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
 * pede a senha atual, o e-mail novo só vale depois do código enviado a ele, e nada disso vale no "acessar como".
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
            ->has('profile')->has('phone')->has('communications')->missing('signature')->missing('logins'));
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
        $this->get(EmailChanges::url($u))->assertRedirect(route('login', ['aviso' => 'email']));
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

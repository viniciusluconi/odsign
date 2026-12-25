<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\SmsAction;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Services\FeatureManager;
use App\Services\PhoneVerification;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\LoginHelpers;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * O celular é opcional (25/12/2026, docs/modulos/cadastro-publico.md): não trava o primeiro acesso, e o Início convida a confirmá-lo até
 * a pessoa confirmar ou tocar em Agora não. WhatsApp por QR Code e SMS Mais simulados.
 */
class PhoneInviteTest extends TestCase
{
    use LoginHelpers, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->smsReady();
        $this->whatsappReady();
        $this->turn(true);
    }

    public function test_the_home_invites_until_the_person_confirms_or_says_not_now(): void
    {
        $user = $this->person();
        $this->actingAs($user)->get(route('home'))->assertOk()->assertInertia(fn ($p) => $p->component('Home')->where('phoneInvite', true)->missing('preview'));

        $this->post(route('home.phone.dismiss'))->assertRedirect(route('home'));
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('phoneInvite', false));
        $this->assertNotNull($user->fresh()->phone_invite_dismissed_at);
        $this->assertSame(0, ActivityLog::where('action', 'updated')->where('target_type', class_basename($user))->where('target_id', (string) $user->id)->count(), 'dispensar o convite não é atividade');
        // Dispensado, Meu perfil continua confirmando o número, e volta para lá.
        $this->get(route('phone.show', ['voltar' => 'perfil']))->assertInertia(fn ($p) => $p->where('optional', true)->where('fromProfile', true));
        $this->confirm('(11) 98765-4321')->assertRedirect(route('settings.profile'));

        $other = $this->person();
        $this->actingAs($other)->get(route('phone.show'))->assertInertia(fn ($p) => $p->component('Auth/VerifyPhone')
            ->where('optional', true)->where('fromProfile', false)->where('signsIn', true)->where('changing', false)->has('channels', 2)->missing('preview'));
        $this->flushSession();
        $this->actingAs($other);
        $this->confirm('(21) 98765-4321')->assertRedirect(route('home'));
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('phoneInvite', false));
    }

    /** O convite promete entrar só com o celular: só aparece para quem passa a entrar assim. */
    public function test_the_invite_is_only_for_who_will_enter_with_the_phone(): void
    {
        $invited = fn (User $u, array $session = []) => $this->actingAs($u)->withSession($session)->get(route('home'))->viewData('page')['props']['phoneInvite'];
        $this->assertTrue($invited($this->person()));
        $this->assertFalse($invited($this->person(['phone' => '5511987650000', 'phone_verified_at' => now()])));
        // No "acessar como", o celular é da própria pessoa.
        $this->assertFalse($invited($this->person(), ['impersonator_id' => User::factory()->superadmin()->create()->id]));
        $this->flushSession();

        $authenticator = $this->person(['two_factor_method' => TwoFactor::TOTP, 'two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()]);
        $this->assertFalse($invited($authenticator), 'com o app autenticador, a pessoa não entra pelo celular');
        $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('optional', true)->where('signsIn', false));

        $this->turn(false);
        $this->assertFalse($invited($this->person()));
        $this->turn(true);
        WhatsappAction::where('action', 'phone_verification')->update(['active' => false]);
        SmsAction::where('action', 'phone_verification')->update(['active' => false]);
        $this->assertFalse($invited($this->person()), 'sem canal para o código');
    }

    public function test_impersonation_does_not_dismiss_the_invite(): void
    {
        $user = $this->person();
        $this->actingAs($user)->withSession(['impersonator_id' => User::factory()->superadmin()->create()->id])->post(route('home.phone.dismiss'));
        $this->assertNull($user->fresh()->phone_invite_dismissed_at);
    }

    public function test_the_confirmation_is_required_only_when_the_superadmin_turns_it_on(): void
    {
        $user = $this->person();
        foreach ([WhatsappAction::class, SmsAction::class] as $action) {
            $action::where('action', 'phone_verification')->update(['options' => null]);
            $this->fresh();
            $this->assertFalse(app(PhoneVerification::class)->required(), 'nasce opcional');
            $action::where('action', 'phone_verification')->update(['options' => ['required' => true]]);
            $this->fresh();
            $this->actingAs($user)->get(route('home'))->assertRedirect(route('phone.show'));
            $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('optional', false));
            $action::where('action', 'phone_verification')->update(['options' => ['required' => false]]);
            $this->fresh();
            $this->get(route('home'))->assertOk();
        }
    }

    /** A publicação desliga a exigência nos dois canais, sem mexer no texto de cada ação nem em quem já confirmou. */
    public function test_the_migration_turns_the_requirement_off_and_keeps_the_rest(): void
    {
        WhatsappAction::where('action', 'phone_verification')->update(['options' => ['required' => true, 'text' => 'Código {{codigo}}']]);
        SmsAction::where('action', 'phone_verification')->update(['options' => ['required' => true]]);
        WhatsappAction::where('action', 'login_code')->update(['options' => ['text' => 'Entrar: {{codigo}}']]);
        Schema::table('users', fn ($t) => $t->dropColumn('phone_invite_dismissed_at'));

        (require database_path('migrations/2026_12_25_220001_make_phone_confirmation_optional.php'))->up();

        $this->fresh();
        $this->assertSame(['required' => false, 'text' => 'Código {{codigo}}'], WhatsappAction::find('phone_verification')->options);
        $this->assertSame(['required' => false], SmsAction::find('phone_verification')->options);
        $this->assertSame(['text' => 'Entrar: {{codigo}}'], WhatsappAction::find('login_code')->options);
        $this->assertFalse(app(PhoneVerification::class)->required());
        $this->assertSame([null], DB::table('users')->where('id', $this->person()->id)->pluck('phone_invite_dismissed_at')->all());
    }

    /** Por SMS, só celular do Brasil: o de fora recebe pelo WhatsApp, também se a tela pedir SMS. */
    public function test_a_foreign_number_gets_the_code_by_whatsapp(): void
    {
        $this->actingAs($this->person())->post(route('phone.send'), ['phone' => '+351 912 345 678', 'channel' => 'sms'])->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Código enviado pelo WhatsApp para '.Phone::mask('351912345678').'.');
        $this->assertSame([1, 0], [$this->whatsappTexts()->count(), count($this->smsTexts())]);
        $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('step', 'code')->where('channel', 'whatsapp')->where('via', 'whatsapp'));
    }

    public function test_without_whatsapp_a_foreign_number_is_told_why_and_nothing_leaves(): void
    {
        WhatsappAction::where('action', 'phone_verification')->update(['active' => false]);
        $this->fresh();
        $this->actingAs($this->person())->post(route('phone.send'), ['phone' => '+351 912 345 678', 'channel' => 'sms'])->assertSessionHasErrors(['phone' => 'Por SMS, só enviamos para celular do Brasil.']);
        $this->assertSame([], $this->smsTexts());
        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'sms'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->smsTexts());
    }

    /** Com o número do QR Code fora do ar, a reserva por SMS também só vale para celular do Brasil. */
    public function test_the_sms_reserve_does_not_try_a_foreign_number(): void
    {
        app(QrConnection::class)->remember(['status' => 'STOPPED']);
        $this->actingAs($this->person())->post(route('phone.send'), ['phone' => '+351 912 345 678', 'channel' => 'whatsapp'])->assertSessionHasErrors('phone');
        $this->assertSame([], $this->smsTexts());
        $this->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'whatsapp'])->assertSessionHas('success', 'Código enviado por SMS para +55 11 •••••-4321.');
        $this->assertCount(1, $this->smsTexts());
    }

    protected function person(array $extra = []): User
    {
        return User::factory()->create($extra + ['phone' => null, 'phone_verified_at' => null]);
    }

    /** Pede o código pelo WhatsApp e o digita. */
    protected function confirm(string $phone): TestResponse
    {
        $this->post(route('phone.send'), ['phone' => $phone, 'channel' => 'whatsapp'])->assertSessionHasNoErrors();
        preg_match('/\b\d{6}\b/', (string) $this->whatsappTexts()->last(), $code);

        return $this->post(route('phone.verify'), ['code' => $code[0] ?? ''])->assertSessionHasNoErrors();
    }

    protected function turn(bool $on): void
    {
        app(FeatureManager::class)->sync();
        Feature::where('key', PhoneLogin::FEATURE)->update(['default_enabled' => $on]);
        app(FeatureManager::class)->flush();
    }

    /** Os serviços guardam as ações lidas: cada mudança vale no pedido seguinte. */
    protected function fresh(): void
    {
        $this->app->forgetInstance(WhatsAppService::class);
        $this->app->forgetInstance(SmsService::class);
    }
}

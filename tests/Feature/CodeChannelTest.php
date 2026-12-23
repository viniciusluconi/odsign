<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappTemplate;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesSms;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Código pedido pelo WhatsApp que sai por SMS (a última reserva do número conectado por QR Code): a tela, a trilha e a
 * evidência da assinatura dizem por onde ele saiu de verdade.
 */
class CodeChannelTest extends TestCase
{
    use FakesSms, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->whatsappReady();
        $this->smsReady(['signing_code', 'password_reset', 'phone_verification']);
    }

    protected function whatsappDown(): void
    {
        app(QrConnection::class)->remember(['status' => 'FAILED']);
    }

    /** Envelope em que a pessoa recebe por e-mail e confirma com o código pelo WhatsApp. */
    protected function envelopeWithCode(array $extra = []): Envelope
    {
        return $this->sent(User::factory()->create(), [$this->person('Maria Teste', 'maria@teste.test', '(11) 98765-4321', $extra + ['auth_method' => 'whatsapp', 'auth_methods' => ['whatsapp']])]);
    }

    /** @return array<string, mixed> props da página de assinatura */
    protected function page(string $token): array
    {
        return $this->get(route('signing.show', $token))->assertOk()->viewData('page')['props'];
    }

    public function test_code_that_left_by_sms_is_called_sms_on_the_screen_the_trail_and_the_document(): void
    {
        $env = $this->envelopeWithCode();
        $token = $this->tokenFrom($this->mailsTo('maria@teste.test')->last());
        auth()->logout();
        $this->whatsappDown();
        $this->assertSame('whatsapp', $this->page($token)['auth']['token']['via'], 'antes do pedido, a forma escolhida');

        $this->post(route('signing.consent', $token));
        $this->postJson(route('signing.token.send', $token))->assertOk()->assertJson(['via' => 'sms']);
        $this->assertCount(1, $this->smsTexts());
        $this->assertCount(0, $this->whatsappTexts());
        $this->assertSame(['whatsapp', 'sms'], [$this->page($token)['auth']['token']['channel'], $this->page($token)['auth']['token']['via']]);
        $this->post(route('signing.finish', $token), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('signing.finish', $token), ['code' => $this->smsCode()])->assertSessionHasNoErrors();

        $trail = AuditEvent::where('envelope_id', $env->id)->whereIn('action', ['sms_code_sent', 'sms_code_failed', 'signature_token_verified', 'signed'])->orderBy('id')->pluck('description', 'action');
        $this->assertSame(['sms_code_sent', 'sms_code_failed', 'signature_token_verified', 'signed'], $trail->keys()->all());
        $this->assertStringNotContainsStringIgnoringCase('whatsapp', $trail->implode(' '));
        $r = $env->recipients->first()->fresh();
        $this->assertStringContainsString('Código de 6 dígitos enviado por SMS', (string) $r->authEvidence());
        $this->assertStringContainsString('confirmada por código enviado por SMS', $r->methodLabel());

        $html = view('pdf.certificate', ['envelope' => $env->fresh(), 'mode' => 'trail', 'completedAt' => $env->fresh()->completed_at])->render();
        $this->assertStringContainsString('Código de 6 dígitos enviado por SMS', $html);
        $this->assertStringNotContainsString('enviado pelo WhatsApp', $html);
    }

    public function test_code_that_left_by_whatsapp_keeps_saying_whatsapp(): void
    {
        $env = $this->envelopeWithCode();
        $token = $this->tokenFrom($this->mailsTo('maria@teste.test')->last());
        auth()->logout();
        $this->post(route('signing.consent', $token));
        $this->postJson(route('signing.token.send', $token))->assertOk()->assertJson(['via' => 'whatsapp']);
        preg_match('/\*(\d{6})\*/', (string) $this->whatsappTexts()->last(), $m);
        $this->post(route('signing.finish', $token), ['code' => $m[1]])->assertSessionHasNoErrors();
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'whatsapp_code_sent')->exists());
        $this->assertStringContainsString('enviado pelo WhatsApp', (string) $env->recipients->first()->fresh()->authEvidence());
    }

    /** Envelopes antigos e da API: o código para abrir o documento. */
    public function test_opening_code_that_left_by_sms_is_called_sms(): void
    {
        $env = $this->envelopeWithCode();
        $r = $env->recipients->first();
        $r->update(['whatsapp_auth' => true, 'auth_method' => 'link']);
        $token = $this->tokenFrom($this->mailsTo('maria@teste.test')->last());
        auth()->logout();
        $this->whatsappDown();
        $this->post(route('signing.whatsapp.send', $token))->assertSessionHasNoErrors();
        $this->assertSame('sms', $this->page($token)['whatsapp']['via']);
        $this->post(route('signing.whatsapp.verify', $token), ['code' => $this->smsCode()])->assertSessionHasNoErrors();
        $this->assertSame('sign', $this->page($token)['state']);

        $this->assertSame([], AuditEvent::where('envelope_id', $env->id)->where('action', 'like', 'whatsapp_%')->pluck('action')->all());
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'sms_verified')->exists());
        $this->assertStringContainsString('confirmação por código por SMS', $r->fresh()->methodLabel());
    }

    public function test_phone_confirmation_says_sms(): void
    {
        $user = User::factory()->create(['phone' => null, 'phone_verified_at' => null]);
        $this->whatsappDown();
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '(11) 98765-4321', 'channel' => 'whatsapp'])->assertSessionHas('success', 'Código enviado por SMS para +55 11 •••••-4321.');
        $this->get(route('phone.show'))->assertInertia(fn ($p) => $p->where('channel', 'whatsapp')->where('via', 'sms'));
        $this->post(route('phone.verify'), ['code' => $this->smsCode()])->assertSessionHasNoErrors();
        $this->assertSame('5511987654321', $user->fresh()->phone);
    }

    /** Dizer o canal de verdade revelaria quais e-mails têm conta: o texto cita a reserva para todos. */
    public function test_password_page_is_the_same_for_any_email(): void
    {
        User::factory()->create(['email' => 'ana@teste.test', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
        $this->whatsappDown();
        $props = fn (string $email) => collect($this->followingRedirects()->post(route('password.whatsapp'), ['email' => $email])->viewData('page')['props'])->only(['channel', 'smsReserve', 'resendIn'])->all();
        $known = $props('ana@teste.test');
        $this->assertCount(1, $this->smsTexts());
        $this->assertEquals(['channel' => 'whatsapp', 'smsReserve' => true, 'resendIn' => 60], $known);
        $this->assertSame($known, $props('ninguem@teste.test'));
    }

    /** A Cloud API, primeira reserva, está pronta mas a Meta recusa: o SMS é a última, e o código não se perde. */
    public function test_code_goes_by_sms_when_the_cloud_api_refuses_it(): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => ['token' => 'EAAtoken', 'waba_id' => '123456', 'phone_number_id' => '987654', 'app_id' => '11', 'app_secret' => 'sec', 'verify_token' => 'v']]);
        app(IntegrationConfigurator::class)->apply();
        $template = WhatsappTemplate::create(['meta_id' => '55', 'name' => 'odsign_codigo', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação.'], ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Copiar código', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]],
        ]]);
        WhatsappAction::where('action', 'password_reset')->update(['whatsapp_template_id' => $template->id, 'mapping' => json_encode(['body.1' => 'codigo', 'button.0' => 'codigo'])]);
        app(WhatsAppService::class)->forget();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Error validating access token', 'code' => 190]], 401)]);
        $this->whatsappDown();
        $this->assertTrue(app(WhatsAppService::class)->cloudReady('password_reset'));

        $user = User::factory()->create(['phone' => '5511987654321', 'phone_verified_at' => now()]);
        $codes = app(WhatsAppCodes::class);
        $codes->send('password', $user, $user->phone);
        $this->assertCount(1, $this->smsTexts());
        $this->assertSame('sms', $codes->sentVia('password', $user));
        $this->assertNotNull($codes->verify('password', $user, $this->smsCode())->consumed_at);
    }
}

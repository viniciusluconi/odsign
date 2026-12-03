<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\User;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\IntegrationConfigurator;
use App\Services\SignupService;
use App\Services\SignupWhatsApp;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Cadastro público confirmado pelo WhatsApp (modelo confirmacao_cadastro com os botões Confirmar e Cancelar), sem
 * código: só vale o toque na mensagem enviada, vindo do número que a recebeu, enquanto o pedido vale. Desligado ou
 * sem o modelo aprovado, o cadastro segue com o código por SMS. Meta simulada.
 */
class SignupWhatsAppTest extends TestCase
{
    protected const SECRET = 'segredo-do-app';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
    }

    protected function ready(bool $approved = true): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        WhatsappTemplate::create(['meta_id' => '1885033779349104', 'name' => SignupWhatsApp::TEMPLATE, 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => $approved ? 'APPROVED' : 'PENDING', 'parameter_format' => 'POSITIONAL', 'components' => [
            ['type' => 'BODY', 'text' => 'Olá, {{1}}. Recebemos o pedido de cadastro no ODSign com este número. Você confirma o cadastro?', 'example' => ['body_text' => [['Maria']]]],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Confirmar'], ['type' => 'QUICK_REPLY', 'text' => 'Cancelar']]],
        ], 'variables' => ['body.1' => 'nome']]);
        $plan = Plan::factory()->create(['name' => 'Starter', 'price' => 0, 'max_users' => 1, 'max_envelopes_month' => 5]);
        Setting::put('signup.enabled', '1');
        Setting::put('signup.plan_id', (string) $plan->id);
        Setting::put(SignupWhatsApp::SETTING, '1');
        // Celular do Brasil vai sem o 9 para a Meta (MetaClient); a resposta vem desse wa_id.
        $n = 0;
        Http::fake(['graph.facebook.com/*' => function (HttpRequest $r) use (&$n) {
            $n++;
            $to = (string) ($r->data()['to'] ?? '');

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => $to, 'wa_id' => ltrim($to, '+')]], 'messages' => [['id' => "wamid.OUT{$n}"]]]);
        }]);
    }

    /** @return list<array<string, mixed>> envios de um tipo (template, text) */
    protected function sent(string $type): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0]->data())->filter(fn ($d) => ($d['type'] ?? null) === $type)->values()->all();
    }

    protected function tap(string $from, string $button, string $context, string $id): void
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '15550783881', 'phone_number_id' => '222'],
            'contacts' => [['profile' => ['name' => 'Ana'], 'wa_id' => $from]],
            'messages' => [['from' => $from, 'id' => $id, 'timestamp' => (string) now()->timestamp, 'type' => 'button', 'context' => ['from' => '15550783881', 'id' => $context], 'button' => ['payload' => $button, 'text' => $button]]],
        ]]]]]]);
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body)->assertOk();
    }

    protected function details(string $email, string $phone = '(45) 99912-3470'): void
    {
        $this->post(route('signup.start'), ['email' => $email])->assertRedirect(route('signup'));
        $this->post(route('signup.details'), ['first_name' => 'Ana Paula', 'last_name' => 'Souza', 'phone' => $phone, 'password' => 'segredo1'])
            ->assertRedirect(route('signup'))->assertSessionHas('success');
    }

    public function test_signup_is_confirmed_by_the_whatsapp_button_without_a_code(): void
    {
        $this->ready();
        $this->assertSame([], app(SignupService::class)->issues(), 'com o WhatsApp pronto, o SMS não é preciso');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('available', true));
        $this->details('ana@teste.test');

        $template = $this->sent('template')[0];
        $this->assertSame([SignupWhatsApp::TEMPLATE, '+554599123470', 'Ana'], [$template['template']['name'], $template['to'], $template['template']['components'][0]['parameters'][0]['text']]);
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'whatsapp')->where('whatsapp.status', 'waiting')->where('whatsapp.sms', false)->where('confirmBy', 'whatsapp'));
        $this->post(route('signup.whatsapp.complete'))->assertSessionHasErrors('whatsapp');
        $this->assertSame(0, User::count());

        // Outro número tocando na mesma mensagem não confirma.
        $this->tap('5511988887777', 'Confirmar', 'wamid.OUT1', 'wamid.IN1');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('whatsapp.status', 'waiting'));

        // O número que recebeu (wa_id sem o 9) toca em Confirmar: confirmado, com a resposta na conversa.
        $this->tap('554599123470', 'Confirmar', 'wamid.OUT1', 'wamid.IN2');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('whatsapp.status', 'confirmed'));
        $this->assertCount(1, $this->sent('text'), 'só a resposta da confirmação, sem a resposta automática do atendimento');
        $this->assertStringContainsString('cadastro confirmado', $this->sent('text')[0]['text']['body']);

        $this->post(route('signup.whatsapp.complete'))->assertRedirect();
        $user = User::where('email', 'ana@teste.test')->firstOrFail();
        $this->assertSame('5545999123470', $user->phone, 'o celular informado, com o 9');
        $this->assertNotNull($user->phone_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(Signup::first()->completed_at);
    }

    public function test_cancel_is_not_an_opt_out_and_a_late_or_expired_tap_does_not_confirm(): void
    {
        $this->ready();
        $this->details('bia@teste.test', '(11) 98765-4321');
        $this->tap('551187654321', 'Cancelar', 'wamid.OUT1', 'wamid.IN1');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'whatsapp')->where('whatsapp.status', 'canceled'));
        $reply = WhatsappReply::where('wamid', 'wamid.IN1')->firstOrFail();
        $this->assertSame('text', $reply->intent, '"CANCELAR" aqui não é o pedido para parar o marketing');
        $this->assertStringContainsString('não foi confirmado', $this->sent('text')[0]['text']['body']);

        // Depois de cancelar, Confirmar na mesma mensagem não muda a resposta; uma nova confirmação recomeça.
        $this->tap('551187654321', 'Confirmar', 'wamid.OUT1', 'wamid.IN2');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('whatsapp.status', 'canceled'));
        $this->post(route('signup.whatsapp.resend'))->assertSessionHas('success');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('whatsapp.status', 'waiting'));

        // Fora do prazo: expirada, e o toque atrasado só recebe o aviso.
        $this->travel(SignupWhatsApp::VALID_MINUTES + 1)->minutes();
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('whatsapp.status', 'expired'));
        $this->tap('551187654321', 'Confirmar', 'wamid.OUT4', 'wamid.IN3');
        $this->assertStringContainsString('expirou', collect($this->sent('text'))->last()['text']['body']);
        $this->post(route('signup.whatsapp.complete'))->assertSessionHasErrors('whatsapp');
        $this->assertSame(0, User::count());
    }

    public function test_without_the_approved_template_or_switched_off_the_signup_keeps_the_sms_code(): void
    {
        $this->ready(approved: false);
        $this->assertFalse(app(SignupWhatsApp::class)->available());
        $this->assertContains('O modelo '.SignupWhatsApp::TEMPLATE.' ainda não foi aprovado pela Meta.', app(SignupWhatsApp::class)->issues());
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('confirmBy', 'sms'));

        WhatsappTemplate::query()->update(['status' => 'APPROVED']);
        Setting::put(SignupWhatsApp::SETTING, '0');
        $this->assertFalse(app(SignupWhatsApp::class)->available(), 'nasce desligada');
        $this->assertNotEmpty(collect(app(SignupService::class)->issues())->filter(fn ($i) => str_starts_with($i, 'SMS › ')), 'sem o WhatsApp, o cadastro precisa do SMS');
    }
}

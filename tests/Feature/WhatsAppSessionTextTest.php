<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappTemplate;
use App\Models\WhatsappWindow;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\ConversationWindows;
use App\Services\WhatsApp\PlainTexts;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Texto comum na Cloud API com a conversa aberta (15/12/2026): quem escreveu ao número nas últimas 24 h recebe o mesmo
 * texto do QR Code (editado em Superadmin › WhatsApp › Mensagens) no lugar do modelo; do que chega, só o número em hash
 * e a hora, e só com a opção ligada. Nunca chama a Meta de verdade (Http::fake).
 */
class WhatsAppSessionTextTest extends TestCase
{
    protected const SECRET = 'segredo-do-app';

    protected const PHONE = '5511987654321';

    /** Recusar o texto comum como a Meta faz com a conversa fechada (131047). */
    protected bool $refuseText = false;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $code = WhatsappTemplate::create(['meta_id' => '9001', 'name' => 'odsign_codigo', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação. Para sua segurança, não o compartilhe.'],
        ]]);
        $built = TemplateBuilder::build(['name' => 'odsign_convite', 'language' => 'pt_BR'] + WhatsAppActions::recommended()['odsign_convite_v2']);
        $invite = WhatsappTemplate::create(['meta_id' => '9002', 'name' => 'odsign_convite', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
        foreach (WhatsAppActions::ACTIONS as $key => $def) {
            $t = $def['category'] === 'AUTHENTICATION' ? $code : $invite;
            WhatsappAction::create(['action' => $key, 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, $def['variables']), 'options' => $key === 'phone_verification' ? ['required' => false] : null]);
        }
        $n = 0;
        Http::fake(['graph.facebook.com/v27.0/222/messages*' => function (HttpRequest $r) use (&$n) {
            if ($r['type'] === 'text' && $this->refuseText) {
                return Http::response(['error' => ['message' => 'Re-engagement message', 'code' => 131047]], 400);
            }
            $n++;

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '+'.self::PHONE, 'wa_id' => self::PHONE]], 'messages' => [['id' => "wamid.TESTE{$n}"]]]);
        }]);
    }

    /** Mensagem que chega ao número (texto livre, que não pode ser guardado), pelo webhook assinado da Meta. */
    protected function incoming(string $from = '551187654321', ?int $at = null): void
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'contacts' => [['profile' => ['name' => 'Maria'], 'wa_id' => $from]],
            'messages' => [['from' => $from, 'id' => 'wamid.IN'.random_int(1, 99999), 'timestamp' => (string) ($at ?? now()->timestamp), 'type' => 'text', 'text' => ['body' => 'Segredo que não pode ficar guardado']]],
        ]]]]]]);
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body)->assertOk();
    }

    /** @return list<array<string, mixed>> o que foi enviado à Meta */
    protected function sent(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), '/messages'))->map(fn (HttpRequest $r) => $r->data())->values()->all();
    }

    public function test_only_the_hashed_number_and_the_time_are_kept_and_only_when_enabled(): void
    {
        $windows = app(ConversationWindows::class);
        $this->incoming();
        $this->assertSame(0, WhatsappWindow::count());
        $this->assertFalse($windows->open(self::PHONE));

        $this->actingAs(User::factory()->superadmin()->create())->put(route('superadmin.whatsapp.session-text'), ['enabled' => true])->assertSessionHasNoErrors();
        $this->incoming(); // wa_id sem o 9, como a Meta devolve para celular brasileiro antigo
        $this->assertSame(['key', 'last_at'], Schema::getColumnListing('whatsapp_windows'));
        $row = WhatsappWindow::first();
        $this->assertStringNotContainsString('87654321', $row->key);
        $this->assertTrue($windows->open(self::PHONE));
        $this->assertTrue($windows->open('551187654321'));
        $this->assertFalse($windows->open('5511912345678'));
        $this->assertSame(1, $windows->count());
        $this->get(route('superadmin.whatsapp.index', ['tab' => 'actions']))->assertInertia(fn ($p) => $p->where('sessionText', ['enabled' => true, 'open' => 1]));

        // Mensagem antiga reentregue pela Meta não reabre; 24 h depois, fecha e o registro é apagado pelo model:prune.
        $this->incoming('5511912345678', now()->subDays(2)->timestamp);
        $this->assertSame(1, WhatsappWindow::count());
        $this->travel(23)->hours();
        $this->assertFalse($windows->open(self::PHONE));
        $this->travel(2)->hours();
        $this->artisan('model:prune', ['--model' => [WhatsappWindow::class]])->assertSuccessful();
        $this->assertSame(0, WhatsappWindow::count());

        // Desligar apaga o que havia.
        $this->travelBack();
        $this->incoming();
        $this->put(route('superadmin.whatsapp.session-text'), ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertSame(0, WhatsappWindow::count());
        $this->assertFalse($windows->enabled());
    }

    public function test_open_conversation_gets_the_edited_plain_text_and_the_template_is_the_fallback(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.whatsapp.session-text'), ['enabled' => true]);
        $this->put(route('superadmin.whatsapp.actions.update', 'signing_reminder'), ['template_id' => WhatsappAction::find('signing_reminder')->whatsapp_template_id, 'active' => true, 'text' => '{{nome}}, falta assinar *{{documento}}*: {{link}}'])->assertSessionHasNoErrors();
        $service = app(WhatsAppService::class);
        $plan = Plan::factory()->create(['max_whatsapp_month' => 5]);
        $account = Account::factory()->create(['plan_id' => $plan->id]);
        $values = ['nome' => 'Maria Souza', 'documento' => 'Contrato', 'link' => 'abcdefghijk12', 'prazo' => 'sem prazo definido'];

        // Conversa fechada: o modelo.
        $service->queue('signing_reminder', self::PHONE, $values, ['account_id' => $account->id]);
        $this->assertSame('template', collect($this->sent())->last()['type']);

        // Conversa aberta: o texto editado, pela fila, contando na cota como o modelo.
        $this->incoming();
        $m = $service->queue('signing_reminder', self::PHONE, $values, ['account_id' => $account->id])->fresh();
        $last = collect($this->sent())->last();
        $this->assertSame(['text', 'Maria, falta assinar *Contrato*: '.PlainTexts::link('abcdefghijk12')], [$last['type'], $last['text']['body']]);
        $this->assertSame(['accepted', null, true], [$m->status, $m->template_name, $m->counts_quota]);
        $this->assertSame(2, $service->quota($account->fresh())['used']);

        // Código agora: o texto padrão com o código, sem o modelo de autenticação.
        $code = $service->sendNow('phone_verification', self::PHONE, ['codigo' => '483920']);
        $this->assertStringStartsWith('*483920* é o seu código de verificação do *'.config('app.name').'*', collect($this->sent())->last()['text']['body']);
        $this->assertNull($code->fresh()->template_name);

        // A Meta recusou o texto (a conversa fechou antes do previsto): vai o modelo, no mesmo registro.
        $this->refuseText = true;
        $again = $service->sendNow('phone_verification', self::PHONE, ['codigo' => '111222']);
        $this->assertSame(['template', 'odsign_codigo'], [collect($this->sent())->last()['type'], $again->fresh()->template_name]);
        $this->assertSame('accepted', $again->fresh()->status);
        $this->refuseText = false;

        // A assinatura pelo WhatsApp (PDF e botões) nunca sai como texto; o teste do Superadmin avisa quando foi o texto.
        $this->assertNull($service->sessionText('signing_whatsapp', self::PHONE, $values));
        $this->post(route('superadmin.whatsapp.actions.test', 'signing_invite'), ['phone' => '(11) 98765-4321'])
            ->assertSessionHas('success', 'Mensagem de teste enviada como texto comum: a conversa com este celular está aberta.');
    }

    public function test_switch_off_keeps_the_templates(): void
    {
        $this->incoming();
        app(WhatsAppService::class)->sendNow('password_reset', self::PHONE, ['codigo' => '123456']);
        $this->assertSame('template', collect($this->sent())->last()['type']);
        $this->assertNull(app(WhatsAppService::class)->sessionText('password_reset', self::PHONE, []));
    }
}

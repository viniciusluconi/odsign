<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ConsentEvent;
use App\Models\Integration;
use App\Models\JourneySend;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SupportContact;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\Consent\MarketingConsent;
use App\Services\IntegrationConfigurator;
use App\Services\Journeys\JourneyService;
use App\Services\Journeys\JourneySteps;
use App\Services\Support\AppSupport;
use App\Services\Support\SiteSupport;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Quem conversa pelo chat do site com nome e WhatsApp (docs/estrategia-whatsapp.md, seção 12): a pergunta das ofertas
 * uma vez por contato, com a prova do aceite, e as saídas (SAIR e o erro 131050); o contato na agenda do Chat do
 * WhatsApp (e o nome dele nas conversas do mesmo número, com os modelos de marketing liberados pelo aceite); a jornada
 * de quem não se cadastrou (retorno, como funciona e planos), com as regras do marketing; e a resposta da equipe pelo
 * WhatsApp quando a pessoa saiu do chat. Nunca chama a Meta de verdade (Http::fake).
 */
class SiteChatLeadsTest extends TestCase
{
    protected const TOKEN = 'EAAG-TOKEN-SECRETO-123';

    /** Terça-feira, 10h de Brasília: dentro do horário do marketing. */
    protected const TUESDAY = '2026-11-17 13:00:00';

    /** O que o site (fora do app) manda à API pública: a chave dele, quem está no site e o token da conversa. */
    protected const SITE = ['X-Site-Key' => 'chave-do-site', 'X-Visitor-Ip' => '203.0.113.10', 'X-Visitor-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Carbon::setTestNow(self::TUESDAY);
        config(['site.key' => 'chave-do-site']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $data */
    protected function start(array $data = []): TestResponse
    {
        SiteSupport::save(['enabled' => true]);

        return $this->postJson('/api/public/site/chat/start', $data + [
            'nome' => 'Ana Lima', 'celular' => '(11) 98765-4321', 'mensagem' => 'Quanto custa?', 'pagina' => 'https://odsign.com.br/planos', '_hp' => '', '_t' => time() - 20,
        ], self::SITE)->assertCreated();
    }

    protected function token(TestResponse $res): string
    {
        return (string) $res->json('token');
    }

    protected function offers(string $token, mixed $accept): TestResponse
    {
        return $this->postJson('/api/public/site/chat/offers', ['aceite' => $accept], self::SITE + ['X-Chat-Token' => $token]);
    }

    protected function app(string $name, mixed $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $parameters, false);
    }

    /** WhatsApp ligado, número de relacionamento, portfólio verificado e os modelos (jornadas e recomendados) aprovados. */
    protected function whatsappReady(): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => 'segredo', 'verify_token' => 'v', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $n = 9100;
        foreach (WhatsAppActions::relationshipTemplates() + WhatsAppActions::recommended() as $name => $r) {
            $built = TemplateBuilder::build(['name' => $name, 'language' => 'pt_BR', 'header_handle' => 'h-amostra'] + $r);
            WhatsappTemplate::create(['meta_id' => (string) $n++, 'name' => $name, 'language' => 'pt_BR', 'category' => $r['category'], 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
        }
        Setting::put('whatsapp.snapshot', json_encode(['fetched_at' => now()->toIso8601String(), 'error' => null, 'waba' => ['whatsapp_business_manager_messaging_limit' => 'TIER_2K'], 'subscribed' => true, 'numbers' => [
            ['id' => '222', 'display_phone_number' => '+1 555-010-0000', 'status' => 'CONNECTED', 'whatsapp_business_manager_messaging_limit' => 'TIER_2K'],
            ['id' => '444', 'display_phone_number' => '+55 11 3000-0000', 'verified_name' => 'ODSign', 'quality_rating' => 'GREEN', 'status' => 'CONNECTED', 'whatsapp_business_manager_messaging_limit' => 'TIER_2K'],
        ]]));
        $wa = app(WhatsAppService::class);
        $wa->autoLink();
        $wa->setRelationshipNumber('444');
        JourneyService::save(['enabled' => true, 'control_pct' => 0]);
        $n = 0;
        Http::fake(['graph.facebook.com/*' => function () use (&$n) {
            $n++;

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '+5511987654321', 'wa_id' => '551187654321']], 'messages' => [['id' => "wamid.L{$n}"]]]);
        }]);
    }

    /** Parâmetros do corpo de cada modelo enviado à Meta, por nome do modelo. */
    protected function sentBodies(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (HttpRequest $r) => str_contains($r->url(), 'messages') && isset($r['template']))
            ->map(fn (HttpRequest $r) => [$r['template']['name'], array_column(collect($r['template']['components'] ?? [])->firstWhere('type', 'body')['parameters'] ?? [], 'text'), $r['to']])->values()->all();
    }

    protected function contact(array $data = []): SupportContact
    {
        $contact = SupportContact::create(array_diff_key($data, ['created_at' => true]) + ['name' => 'Ana Lima', 'phone' => '5511987654321', 'marketing_whatsapp_at' => now()->subDay(), 'marketing_prompted_at' => now()->subDay()]);
        if (isset($data['created_at'])) {
            $contact->forceFill(['created_at' => $data['created_at']])->save();
        }

        return $contact;
    }

    protected function plans(): void
    {
        Plan::factory()->create(['name' => 'Starter', 'price' => 0, 'cycle' => 'monthly', 'max_envelopes_month' => 5, 'active' => true, 'is_public' => true, 'purchasable' => true, 'sort_order' => 1]);
        Plan::factory()->create(['name' => 'Team', 'price' => 29.9, 'cycle' => 'monthly', 'max_envelopes_month' => 40, 'active' => true, 'is_public' => true, 'purchasable' => true, 'sort_order' => 2]);
        Plan::factory()->create(['name' => 'Team Anual', 'price' => 299, 'cycle' => 'yearly', 'max_envelopes_month' => 40, 'active' => true, 'is_public' => true, 'purchasable' => true, 'sort_order' => 3]);
    }

    // ---------------------------------------------------------------- aceite no chat

    public function test_offers_are_asked_once_per_contact_with_the_proof_and_sair_revokes(): void
    {
        $token = $this->token($res = $this->start());
        $this->assertTrue($res->json('thread.offer'));
        $this->postJson('/api/public/site/chat/offers', ['aceite' => true], self::SITE)->assertNotFound(); // sem o token
        $this->offers($token, 'talvez')->assertStatus(422);

        // Quero receber: o aceite com a prova (o texto mostrado e o botão, o IP e o navegador) e a pergunta não volta.
        $ok = $this->offers($token, true)->assertOk();
        $this->assertSame([false, ''], [$ok->json('offer'), $ok->json('offer_text')]);
        $contact = SupportContact::sole();
        $this->assertNotNull($contact->marketing_whatsapp_at);
        $proof = ConsentEvent::sole();
        $this->assertSame([null, $contact->id, '5511987654321', 'whatsapp', true, 'site_chat', MarketingConsent::contactText(), '203.0.113.10'], [$proof->user_id, $proof->contact_id, $proof->phone, $proof->channel, $proof->granted, $proof->source, $proof->text, $proof->ip]);
        $this->assertStringEndsWith('Resposta: Quero receber.', $proof->text);
        $this->assertSame(1, ActivityLog::where('action', 'support_offers_accepted')->count());
        $this->assertFalse($this->start()->json('thread.offer'), 'outra conversa do mesmo número não pergunta de novo');

        // Agora não: o contato fica de fora do marketing (o pedido para parar fica registrado, sem texto de aceite).
        $other = $this->token($this->start(['celular' => '(21) 99876-5432']));
        $this->offers($other, false)->assertOk()->assertJsonPath('offer', false);
        $declined = SupportContact::where('phone', '5521998765432')->sole();
        $this->assertSame([true, null, true], [(bool) $declined->marketing_prompted_at, $declined->marketing_whatsapp_at, (bool) $declined->marketing_whatsapp_stopped_at]);
        $this->assertFalse(app(MarketingConsent::class)->contactActive($declined));
        $refusal = ConsentEvent::latest('id')->first();
        $this->assertSame([$declined->id, false, 'site_chat', null], [$refusal->contact_id, $refusal->granted, $refusal->source, $refusal->text]);
        $this->assertSame(2, ConsentEvent::count());
        $this->assertSame(1, ActivityLog::where('action', 'support_offers_declined')->count());

        // Celular de outro país: sem pergunta (o marketing só vai para celulares brasileiros).
        $this->assertFalse($this->start(['celular' => '+1 415 555 0100'])->json('thread.offer'));

        // SAIR pelo WhatsApp (a Meta manda o número sem o 9): o contato sai do marketing, com o registro.
        $this->assertSame(1, app(MarketingConsent::class)->revokeWhatsapp('551187654321', 'whatsapp'));
        $this->assertNull($contact->fresh()->marketing_whatsapp_at);
        $this->assertNotNull($contact->fresh()->marketing_whatsapp_stopped_at);
        $this->assertSame([false, 'whatsapp'], [ConsentEvent::latest('id')->first()->granted, ConsentEvent::latest('id')->first()->source]);
    }

    // ---------------------------------------------------------------- agenda do Chat do WhatsApp

    public function test_site_contacts_are_in_the_whatsapp_agenda_and_name_its_conversations(): void
    {
        $this->contact();
        SupportContact::create(['name' => 'Bia Costa', 'phone' => '5521998765432', 'marketing_prompted_at' => now(), 'marketing_whatsapp_stopped_at' => now()]);
        $chat = app(WhatsAppChat::class);

        $rows = collect($chat->contacts()['contacts'])->keyBy('name');
        $this->assertSame(['site', 'Chat do site', '+55 11 98765-4321'], [$rows['Ana Lima']['source'], $rows['Ana Lima']['detail'], $rows['Ana Lima']['phone']]);
        $this->assertSame('Chat do site · não quer ofertas', $rows['Bia Costa']['detail'], 'respondeu "Agora não"');
        $this->assertSame(['Ana Lima'], array_column($chat->contacts('87654321')['contacts'], 'name'), 'a busca pelo número acha o contato do site');

        // Conversa com o número (Nova conversa ou mensagem recebida): o nome vem do chat do site.
        $c = $chat->start('5511987654321');
        $this->assertSame(['Ana Lima', 'site'], [$c->fresh()->contact_name, $c->fresh()->contact_source]);
        $this->assertSame('Ana Lima', $c->fresh()->title());
        // Cadastro do mesmo celular vale mais que o chat do site.
        $plan = Plan::factory()->create();
        User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id, 'name' => 'Ana Lima Souza', 'phone' => '5511987654321']);
        $this->assertSame('Ana Lima Souza', collect($chat->contacts('Ana')['contacts'])->firstWhere('phone', '+55 11 98765-4321')['name']);

        // Modelo de marketing: bloqueado para quem respondeu "Agora não"; liberado para quem não respondeu (sem aceite).
        $this->whatsappReady();
        $sa = User::factory()->superadmin()->create();
        $lead = SupportConversation::create(['wa_id' => '552198765432', 'phone' => '5521998765432', 'last_message_at' => now()]);
        $blocked = collect($this->actingAs($sa)->getJson($this->app('superadmin.whatsapp.chat.templates', $lead))->assertOk()->json('templates'))->firstWhere('name', 'odsign_lead_planos');
        $this->assertStringContainsString('pediu para parar', (string) $blocked['blocked']);
        SupportContact::where('phone', '5521998765432')->update(['marketing_whatsapp_stopped_at' => null]);
        $allowed = collect($this->getJson($this->app('superadmin.whatsapp.chat.templates', $lead))->json('templates'))->firstWhere('name', 'odsign_lead_planos');
        $this->assertNull($allowed['blocked']);
    }

    // ---------------------------------------------------------------- jornada de quem não se cadastrou

    public function test_lead_journey_follows_the_marketing_rules_and_stops_with_an_account(): void
    {
        $this->whatsappReady();
        $this->plans();
        // Conversou ontem às 9h e não respondeu à pergunta das ofertas: o retorno sai hoje às 10h. Quem respondeu "Agora
        // não" e quem tem cadastro, nada.
        $ana = $this->contact(['marketing_whatsapp_at' => null, 'marketing_prompted_at' => null, 'created_at' => Carbon::parse('2026-11-16 09:00', 'America/Sao_Paulo')]);
        $this->contact(['name' => 'Agora Não', 'phone' => '5511911112222', 'marketing_whatsapp_at' => null, 'marketing_whatsapp_stopped_at' => now()->subDay(), 'created_at' => Carbon::parse('2026-11-16 09:00', 'America/Sao_Paulo')]);
        $plan = Plan::factory()->create();
        User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id, 'phone' => '5511933334444']);
        $this->contact(['name' => 'Já Cliente', 'phone' => '5511933334444', 'created_at' => Carbon::parse('2026-11-16 09:00', 'America/Sao_Paulo')]);

        $out = app(JourneyService::class)->run();
        $this->assertSame(1, $out['sent']);
        $row = JourneySend::sole();
        $this->assertSame([null, $ana->id, 'lead_followup', 'sent'], [$row->user_id, (int) $row->contact_id, $row->step, $row->status]);
        $this->assertSame([rtrim((string) config('app.url'), '/').'/cadastro'], $row->links);
        // Pelo número de relacionamento, no formato da Cloud API (celular brasileiro sem o 9).
        $this->assertSame([['odsign_lead_retorno', ['Ana'], '+551187654321']], $this->sentBodies());
        $message = WhatsappMessage::sole();
        $this->assertSame(['lead_followup', '444', null, null], [$message->action, $message->phone_number_id, $message->user_id, $message->account_id]);
        // O botão leva ao cadastro, com o acompanhamento do clique.
        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/cadastro?utm_source=whatsapp', (string) app(JourneyService::class)->click($row->code.'0'));

        // Planos (dia 9): o plano grátis e o preço do pago mensal mais barato, de Superadmin › Planos.
        $plans = JourneySend::create(['contact_id' => $ana->id, 'step' => 'lead_plans', 'reference' => 'site', 'due_at' => now()->subMinute(), 'status' => 'scheduled']);
        // 72 h depois do retorno (intervalo do marketing)...
        $this->assertSame('deferred', app(JourneyService::class)->process($plans));
        Carbon::setTestNow(Carbon::parse('2026-11-23 13:00:00')); // segunda-feira, 10h (20/11 é feriado nacional)
        // ... e com uma conversa do site em andamento, espera 12 h depois dela.
        SupportConversation::create(['channel' => 'site', 'contact_id' => $ana->id, 'name' => 'Ana Lima', 'mode' => 'ai', 'opened_at' => now()->subHour(), 'last_message_at' => now()->subMinutes(5)]);
        $this->assertSame('deferred', app(JourneyService::class)->process($plans->fresh()));
        $this->assertTrue($plans->fresh()->due_at->gte(now()->addHours(11)));
        SupportConversation::query()->update(['closed_at' => now()]);
        $plans->update(['due_at' => now()->subMinute()]);
        $this->assertSame('sent', app(JourneyService::class)->process($plans->fresh()));
        $this->assertSame(['odsign_lead_planos', ['Ana', '5 envelopes por mês', 'R$ 29,90'], '+551187654321'], $this->sentBodies()[1]);
        $this->assertSame(['https://'.config('site.domain').'/planos', rtrim((string) config('app.url'), '/').'/cadastro'], $plans->fresh()->links);

        // Cadastrou-se com o mesmo celular: a etapa seguinte não sai.
        User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id, 'phone' => '5511987654321']);
        $how = JourneySend::create(['contact_id' => $ana->id, 'step' => 'lead_how', 'reference' => 'site', 'due_at' => now()->subMinute(), 'status' => 'scheduled']);
        $this->assertSame('skipped', app(JourneyService::class)->process($how));
        $this->assertSame('O celular já tem cadastro: a pessoa segue as jornadas de usuário.', $how->fresh()->reason);

        // Painel: as etapas do site com a marca de contato do site e o nome informado.
        $stats = collect(app(JourneyService::class)->stats())->keyBy('key');
        $this->assertSame([true, 1], [$stats['lead_followup']['lead'], $stats['lead_followup']['sent']]);
        $this->assertFalse($stats['welcome']['lead']);
        $recent = collect(app(JourneyService::class)->recent())->firstWhere('step', 'lead_plans');
        $this->assertSame(['Ana Lima', true, null], [$recent['user'], $recent['lead'], $recent['account']]);
        $this->assertSame(['lead_followup', 'lead_how', 'lead_plans'], JourneySteps::leadSteps());
    }

    public function test_meta_stop_and_delivery_error_remove_the_lead_consent(): void
    {
        $this->whatsappReady();
        $ana = $this->contact(['created_at' => Carbon::parse('2026-11-16 09:00', 'America/Sao_Paulo')]);
        app(JourneyService::class)->run();
        $message = WhatsappMessage::sole();
        $message->update(['status' => 'failed', 'error_code' => '131050', 'error' => 'A pessoa pediu para parar']);
        app(JourneyService::class)->deliveryFailed($message);
        $this->assertNull($ana->fresh()->marketing_whatsapp_at);
        $this->assertNotNull($ana->fresh()->marketing_whatsapp_stopped_at);
        $this->assertSame(['failed', 'delivery', false], [JourneySend::sole()->status, ConsentEvent::sole()->source, ConsentEvent::sole()->granted]);
    }

    // ---------------------------------------------------------------- resposta da equipe pelo WhatsApp

    public function test_team_reply_goes_to_the_whatsapp_informed_when_the_person_left_the_chat(): void
    {
        $this->whatsappReady();
        $this->start();
        $c = SupportConversation::sole();
        $sa = User::factory()->superadmin()->create(['name' => 'Bruno Equipe']);
        $this->assertSame('whatsapp', $this->actingAs($sa)->getJson($this->app('superadmin.whatsapp.chat.show', $c))->json('conversation.site.reply_notice'));

        // Com o chat aberto, só no chat; fora dele, pelo WhatsApp (o texto numa linha só), no máximo um a cada 30 min.
        $this->postJson($this->app('superadmin.whatsapp.chat.send', $c), ['text' => 'Oi, Ana!'])->assertOk();
        $this->assertSame([], $this->sentBodies());
        Carbon::setTestNow(now()->addMinutes(2));
        $this->postJson($this->app('superadmin.whatsapp.chat.send', $c), ['text' => "O plano Team tem 40 envelopes por mês.\n\nQuer que eu mande o link?"])->assertOk();
        $this->postJson($this->app('superadmin.whatsapp.chat.send', $c), ['text' => 'Fico no aguardo.'])->assertOk();
        $this->assertSame([['odsign_resposta_atendimento', ['Ana', 'O plano Team tem 40 envelopes por mês. Quer que eu mande o link?'], '+551187654321']], $this->sentBodies());
        $this->assertSame(['support_reply', '444'], [WhatsappMessage::sole()->action, WhatsappMessage::sole()->phone_number_id]);
        Mail::assertNothingQueued();

        // Texto longo: cortado em 700 caracteres.
        $this->assertSame(700, mb_strlen(AppSupport::templateText(str_repeat('palavra ', 200))));
        $this->assertSame([], TemplateBuilder::problems(WhatsAppActions::recommended()['odsign_resposta_atendimento']));
    }
}

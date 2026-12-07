<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ConsentEvent;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\JourneySend;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\Subscription;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\Consent\MarketingConsent;
use App\Services\IntegrationConfigurator;
use App\Services\Journeys\JourneyService;
use App\Services\SignupService;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\BusinessHours;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Relacionamento com os clientes pelo WhatsApp (docs/estrategia-whatsapp.md): aceite com prova, boas-vindas, regras do
 * marketing (aceite, número de relacionamento, verificação, horário, teto, intervalo), respostas (SAIR, botões),
 * "parar ofertas" do próprio WhatsApp, falhas de entrega, links de acompanhamento e os modelos aprovados.
 * Nunca chama a Meta de verdade (Http::fake).
 */
class WhatsAppJourneyTest extends TestCase
{
    use TestPlans;

    protected const TOKEN = 'EAAG-TOKEN-SECRETO-123';

    protected const SECRET = 'segredo-do-app';

    /** Terça-feira, 10h de Brasília: dentro do horário do marketing. */
    protected const TUESDAY = '2026-11-17 13:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(self::TUESDAY);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** WhatsApp ligado, os modelos das jornadas aprovados e associados, número de relacionamento e portfólio verificado. */
    protected function journeyReady(string $tier = 'TIER_2K'): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $n = 9100;
        foreach (WhatsAppActions::relationshipTemplates() as $name => $r) {
            $built = TemplateBuilder::build(['name' => $name, 'language' => 'pt_BR', 'header_handle' => 'h-amostra'] + $r);
            WhatsappTemplate::create(['meta_id' => (string) $n++, 'name' => $name, 'language' => 'pt_BR', 'category' => $r['category'], 'status' => 'APPROVED', 'components' => $built['payload']['components'], 'variables' => $built['variables']]);
        }
        $this->snapshot($tier);
        $wa = app(WhatsAppService::class);
        $wa->autoLink();
        $wa->setRelationshipNumber('444');
        JourneyService::save(['enabled' => true, 'control_pct' => 0]);
    }

    protected function snapshot(string $tier): void
    {
        Setting::put('whatsapp.snapshot', json_encode(['fetched_at' => now()->toIso8601String(), 'error' => null, 'waba' => ['whatsapp_business_manager_messaging_limit' => $tier], 'subscribed' => true, 'numbers' => [
            ['id' => '222', 'display_phone_number' => '+1 555-010-0000', 'status' => 'CONNECTED', 'whatsapp_business_manager_messaging_limit' => $tier],
            ['id' => '444', 'display_phone_number' => '+55 11 3000-0000', 'verified_name' => 'ODSign', 'quality_rating' => 'GREEN', 'status' => 'CONNECTED', 'whatsapp_business_manager_messaging_limit' => $tier],
        ]]));
    }

    /** Meta aceita os envios (modelos, marketing e texto). */
    protected function fakeMeta(): void
    {
        $n = 0;
        Http::fake(['graph.facebook.com/*' => function () use (&$n) {
            $n++;

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '+551187654321', 'wa_id' => '551187654321']], 'messages' => [['id' => "wamid.J{$n}"]]]);
        }]);
    }

    protected function customer(array $user = [], ?Plan $plan = null): User
    {
        $plan ??= Plan::factory()->create(['name' => 'Starter', 'price' => 0, 'max_envelopes_month' => 5, 'max_users' => 1, 'max_whatsapp_month' => 0]);
        $account = Account::factory()->create(['plan_id' => $plan->id, 'name' => 'Imobiliária Exemplo', 'created_at' => now()->subDays(2)]);

        return User::factory()->create($user + ['account_id' => $account->id, 'name' => 'Maria Souza', 'phone' => '5511987654321', 'phone_verified_at' => now()]);
    }

    protected function step(User $user, string $step, string $reference = 'teste', array $extra = []): JourneySend
    {
        return JourneySend::create($extra + ['user_id' => $user->id, 'account_id' => $user->account_id, 'step' => $step, 'reference' => $reference, 'due_at' => now()->subMinute(), 'status' => 'scheduled']);
    }

    protected function signedPost(array $payload)
    {
        $body = json_encode($payload);

        return $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body);
    }

    protected function inbound(array $message): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '444'], 'contacts' => [['wa_id' => '551187654321']], 'messages' => [$message + ['from' => '551187654321', 'timestamp' => '1800000000']],
        ]]]]]];
    }

    /** Corpo enviado à Meta numa chamada (texto dos parâmetros do corpo, na ordem). */
    protected function bodyParams(HttpRequest $r): array
    {
        $body = collect($r['template']['components'] ?? [])->firstWhere('type', 'body');

        return array_column($body['parameters'] ?? [], 'text');
    }

    // ---------------------------------------------------------------- modelos aprovados

    public function test_approved_templates_follow_meta_rules_and_the_strategy(): void
    {
        foreach (WhatsAppActions::relationshipTemplates() as $name => $r) {
            $this->assertSame([], TemplateBuilder::problems($r), $name);
            $this->assertStringContainsString('*ODSign*', $r['body'], "{$name}: marca em negrito");
            $this->assertArrayNotHasKey('footer', $r, "{$name}: sem rodapé");
            $this->assertStringNotContainsString('Salve', $r['body'], "{$name}: sem pedir para salvar o número");
            $this->assertLessThanOrEqual(3, count($r['buttons']));
            if ($r['category'] === 'MARKETING' && ! in_array($name, ['odsign_primeira_conclusao'], true)) {
                $this->assertContains('Parar promoções', array_column($r['buttons'], 'text'), "{$name}: saída das ofertas");
            }
        }

        $welcome = TemplateBuilder::build(['name' => 'odsign_boas_vindas', 'language' => 'pt_BR', 'header_handle' => 'h-amostra'] + WhatsAppActions::relationshipTemplates()['odsign_boas_vindas']);
        $this->assertSame(['type' => 'HEADER', 'format' => 'IMAGE', 'example' => ['header_handle' => ['h-amostra']]], $welcome['payload']['components'][0]);
        $this->assertSame('UTILITY', $welcome['payload']['category']);
        $this->assertSame(['header.image' => 'imagem', '@image' => 'boas-vindas', 'body.1' => 'nome', 'body.2' => 'plano', 'body.3' => 'limite', 'button.0' => 'rastreio', 'button.1' => 'rastreio'], $welcome['variables']);
        $buttons = collect($welcome['payload']['components'])->firstWhere('type', 'BUTTONS')['buttons'];
        $this->assertSame(WhatsAppActions::trackBase().'{{1}}', $buttons[0]['url']);

        // Links primeiro e respostas rápidas depois, como a Meta exige.
        $first = TemplateBuilder::build(['name' => 'x', 'language' => 'pt_BR', 'category' => 'MARKETING', 'body' => 'Oi, {{nome}}! Teste de ordem dos botões.', 'buttons' => [['type' => 'reply', 'text' => 'Parar promoções'], ['type' => 'track', 'text' => 'Abrir']]]);
        $this->assertSame(['URL', 'QUICK_REPLY'], array_column(collect($first['payload']['components'])->firstWhere('type', 'BUTTONS')['buttons'], 'type'));
        $this->assertSame('rastreio', $first['variables']['button.0']);
        $this->assertArrayHasKey('buttons', TemplateBuilder::problems(['category' => 'MARKETING', 'body' => 'Oi, {{nome}}! Texto.', 'buttons' => array_fill(0, 3, ['type' => 'track', 'text' => 'Abrir'])]));
        $this->assertArrayHasKey('buttons', TemplateBuilder::problems(['category' => 'UTILITY', 'body' => 'Oi, {{nome}}! Texto.', 'buttons' => [['type' => 'link', 'text' => 'Um'], ['type' => 'link', 'text' => 'Dois']]]));
        $this->assertArrayHasKey('header_image', TemplateBuilder::problems(['category' => 'MARKETING', 'body' => 'Oi, {{nome}}! Texto.', 'header_image' => 'nao-existe']));

        // Formulário de volta a partir do modelo (duplicar/editar no Superadmin).
        $t = new WhatsappTemplate(['name' => 'odsign_boas_vindas', 'language' => 'pt_BR', 'category' => 'UTILITY', 'components' => $welcome['payload']['components'], 'variables' => $welcome['variables']]);
        $form = TemplateBuilder::form($t);
        $this->assertSame('boas-vindas', $form['header_image']);
        $this->assertSame([['type' => 'track', 'text' => 'Abrir o ODSign'], ['type' => 'track', 'text' => 'Central de ajuda']], $form['buttons']);

        // Envio: imagem pelo link público e o código de acompanhamento com o número do botão.
        $components = TemplateSchema::components($t, TemplateSchema::autoMapping($t, WhatsAppActions::get('welcome')['variables']), ['nome' => 'Maria', 'plano' => 'Starter', 'limite' => '5 envelopes por mês', 'rastreio' => 'ABCDEFGHIJ']);
        $this->assertSame(['type' => 'header', 'parameters' => [['type' => 'image', 'image' => ['link' => WhatsAppActions::headerImageUrl('boas-vindas')]]]], $components[0]);
        $this->assertSame(['ABCDEFGHIJ0', 'ABCDEFGHIJ1'], [$components[2]['parameters'][0]['text'], $components[3]['parameters'][0]['text']]);
        $this->assertFileExists(WhatsAppActions::headerImagePath('boas-vindas'));
        $this->assertFileExists(WhatsAppActions::headerImagePath('marca'));
    }

    public function test_superadmin_creates_journey_templates_with_the_header_sample(): void
    {
        $sa = User::factory()->superadmin()->create();
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => ['token' => self::TOKEN, 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'api_version' => 'v27.0']]);
        app(IntegrationConfigurator::class)->apply();
        $n = 500;
        Http::fake([
            'graph.facebook.com/v27.0/333/uploads*' => Http::response(['id' => 'upload:SESSAO1?sig=ASSINADA']),
            'graph.facebook.com/v27.0/upload:SESSAO1*' => Http::response(['h' => '4::aW1hZ2Vt']),
            'graph.facebook.com/v27.0/111/message_templates*' => function (HttpRequest $r) use (&$n) {
                return Http::response(['id' => (string) ++$n, 'status' => 'PENDING', 'category' => $r['category']]);
            },
            'graph.facebook.com/v27.0/5*' => Http::response(['error' => ['message' => 'indisponível', 'code' => 1]], 500),
        ]);

        $this->actingAs($sa)->post(route('superadmin.whatsapp.journeys.templates'))->assertSessionHas('success');
        $this->assertSame(count(WhatsAppActions::relationshipTemplates()), WhatsappTemplate::count());
        // A sessão já vem assinada: a URL vai como a Meta devolveu (sem appsecret_proof, que quebraria a assinatura).
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/upload:SESSAO1?sig=ASSINADA') && $r->header('Authorization')[0] === 'OAuth '.self::TOKEN && $r->header('file_offset')[0] === '0');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'message_templates') && $r['name'] === 'odsign_boas_vindas' && ($r['components'][0]['example']['header_handle'][0] ?? null) === '4::aW1hZ2Vt');
        $this->assertSame('rastreio', WhatsappTemplate::where('name', 'odsign_ajuda')->first()->variables['button.0']);
        // Cada ação de relacionamento já fica com o seu modelo (espera a Meta aprovar).
        $this->assertSame('odsign_limite_atingido', app(WhatsAppService::class)->action('limit_reached')->template->name);
        // O "Criar modelos recomendados" continua só com os 4 de assinatura.
        $this->assertCount(4, WhatsAppActions::recommended());
    }

    // ---------------------------------------------------------------- aceite e boas-vindas

    public function test_signup_records_the_email_consent_and_the_welcome_goes_only_to_who_has_a_phone(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        Setting::put('signup.enabled', '1');
        $plan = app(SignupService::class)->plan(); // o gratuito à venda do catálogo de lançamento
        $signup = Signup::create(['email' => 'maria@exemplo.com', 'first_name' => 'Maria', 'last_name' => 'Souza', 'password' => 'segredo1', 'marketing_opt_in' => true, 'ip' => '203.0.113.7', 'user_agent' => 'Navegador de teste']);

        $user = app(SignupService::class)->complete($signup);

        // A caixa do cadastro é só do e-mail: o WhatsApp vale sem aceite, até a pessoa pedir para parar.
        $this->assertNull($user->fresh()->marketing_whatsapp_at);
        $this->assertNotNull($user->fresh()->marketing_email_at);
        $this->assertTrue(app(MarketingConsent::class)->active($user->fresh(), 'whatsapp'));
        $event = ConsentEvent::where('user_id', $user->id)->sole();
        $this->assertSame(['email', true, 'signup', '203.0.113.7', MarketingConsent::emailText()], [$event->channel, $event->granted, $event->source, $event->ip, $event->text]);
        $this->assertStringNotContainsString('WhatsApp', $event->text);

        // O cadastro não pede o celular (07/12/2026): sem ele, nada sai pelo WhatsApp.
        $this->assertFalse(JourneySend::where('user_id', $user->id)->where('status', 'sent')->exists());
        Http::assertNothingSent();

        JourneySend::query()->delete();
        $user->forceFill(['phone' => '5511987654321', 'phone_verified_at' => now()])->save();
        app(JourneyService::class)->trigger($user, 'welcome', 'signup', null, true);
        $row = JourneySend::where('user_id', $user->id)->where('step', 'welcome')->first();
        $this->assertSame('sent', $row->status);
        $this->assertSame([route('home'), 'https://'.config('site.docs_domain').'/primeiros-passos/primeiro-envelope'], $row->links);
        Http::assertSent(function (HttpRequest $r) use ($row, $plan) {
            $buttons = collect($r['template']['components'] ?? [])->where('type', 'button')->values();

            return str_contains($r->url(), '/444/messages') && $r['template']['name'] === 'odsign_boas_vindas'
                && $this->bodyParams($r) === ['Maria', $plan->name, JourneyService::envelopes($plan->max_envelopes_month)]
                && str_ends_with($r['template']['components'][0]['parameters'][0]['image']['link'], '/whatsapp/boas-vindas.png')
                && $buttons->pluck('parameters.0.text')->all() === [$row->code.'0', $row->code.'1'];
        });
        $this->assertSame('444', WhatsappMessage::find($row->whatsapp_message_id)->phone_number_id);
        $this->assertFalse(app(MarketingConsent::class)->needsPrompt($user->fresh()), 'quem respondeu no cadastro não vê o aviso');
    }

    public function test_signup_without_the_box_gets_no_consent(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        Setting::put('signup.enabled', '1');
        $signup = Signup::create(['email' => 'joao@exemplo.com', 'first_name' => 'João', 'last_name' => 'Silva', 'password' => 'segredo1', 'marketing_opt_in' => false]);

        $user = app(SignupService::class)->complete($signup);

        $this->assertNull($user->fresh()->marketing_whatsapp_at);
        $this->assertSame(0, ConsentEvent::count());
        $this->assertFalse(app(MarketingConsent::class)->needsPrompt($user->fresh()));
        $this->assertNull($user->fresh()->marketing_whatsapp_stopped_at, 'a caixa desmarcada não é pedido para parar');
        $this->assertTrue(app(MarketingConsent::class)->active($user->fresh(), 'whatsapp'));
    }

    public function test_profile_and_banner_record_the_consent_and_impersonation_cannot_change_it(): void
    {
        $user = $this->customer();
        $this->actingAs($user)->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.user.marketing_prompt', true));

        $this->post(route('settings.communications.prompt'), ['accept' => true])->assertSessionHas('success');
        $this->assertNotNull($user->fresh()->marketing_whatsapp_at);
        $this->assertSame(2, ConsentEvent::where('user_id', $user->id)->where('source', 'banner')->where('granted', true)->count());
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.user.marketing_prompt', false));

        $this->put(route('settings.communications.update'), ['whatsapp' => false, 'email' => true])->assertSessionHas('success');
        $this->assertNull($user->fresh()->marketing_whatsapp_at);
        $this->assertNotNull($user->fresh()->marketing_email_at);
        $this->assertTrue(ConsentEvent::where('user_id', $user->id)->where('channel', 'whatsapp')->where('granted', false)->where('source', 'profile')->exists());
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('communications.whatsapp', false)->where('communications.email', true));

        $this->withSession(['impersonator_id' => 999])->put(route('settings.communications.update'), ['whatsapp' => true, 'email' => true])->assertForbidden();
        $this->withSession(['impersonator_id' => 999])->post(route('settings.communications.prompt'), ['accept' => true])->assertForbidden();
        $this->assertNull($user->fresh()->marketing_whatsapp_at);
    }

    public function test_not_now_in_the_banner_stops_the_whatsapp_until_the_person_turns_it_on(): void
    {
        $user = $this->customer();
        // Sem resposta, o WhatsApp aparece ligado em Meu perfil (sem data de aceite) e o e-mail, desligado.
        $this->actingAs($user)->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('communications.whatsapp', true)->where('communications.email', false)->where('communications.since.whatsapp', null));

        $this->post(route('settings.communications.prompt'), ['accept' => false])->assertSessionHas('success');
        $this->assertNotNull($user->fresh()->marketing_whatsapp_stopped_at);
        $this->assertFalse(app(MarketingConsent::class)->active($user->fresh(), 'whatsapp'));
        $this->assertTrue(ConsentEvent::where('user_id', $user->id)->where('channel', 'whatsapp')->where('granted', false)->where('source', 'banner')->exists());
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.user.marketing_prompt', false));
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('communications.whatsapp', false));

        // Ligar de novo em Meu perfil é o aceite (com a prova) e tira o pedido para parar.
        $this->put(route('settings.communications.update'), ['whatsapp' => true, 'email' => false])->assertSessionHas('success');
        $this->assertNull($user->fresh()->marketing_whatsapp_stopped_at);
        $this->assertNotNull($user->fresh()->marketing_whatsapp_at);
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('communications.whatsapp', true)->where('communications.since.whatsapp.source', 'Meu perfil'));
    }

    public function test_first_login_of_an_invited_user_sends_the_team_welcome_but_impersonation_does_not(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        $invited = $this->customer(['role' => 'sender', 'last_login_at' => null]);
        $other = User::factory()->create(['account_id' => $invited->account_id, 'phone' => '5511988887777', 'last_login_at' => null]);

        $this->post('/login', ['email' => $invited->email, 'password' => 'password']);
        $row = JourneySend::where('user_id', $invited->id)->where('step', 'welcome_team')->first();
        $this->assertSame('sent', $row?->status);
        Http::assertSent(fn (HttpRequest $r) => ($r['template']['name'] ?? null) === 'odsign_boas_vindas_equipe' && $this->bodyParams($r) === ['Maria', 'Imobiliária Exemplo', 'Remetente']);

        $this->post('/logout');
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('superadmin.impersonate', $other));
        $this->assertFalse(JourneySend::where('user_id', $other->id)->exists(), 'o "acessar como" não é o acesso da pessoa');
    }

    // ---------------------------------------------------------------- regras do marketing

    public function test_marketing_skips_who_asked_to_stop_and_needs_a_relationship_number_and_a_verified_portfolio(): void
    {
        $this->journeyReady('TIER_250');
        $this->fakeMeta();
        $user = $this->customer();
        $journeys = app(JourneyService::class);

        // Quem pediu para parar (aqui, em Meu perfil) fica de fora; sem o pedido, vai mesmo sem aceite (etapa d).
        app(MarketingConsent::class)->revoke($user, ['whatsapp'], 'profile');
        $this->assertSame('skipped', $journeys->process($this->step($user->fresh(), 'first_send', 'a')));
        $this->assertSame(JourneyService::STOPPED, JourneySend::where('reference', 'a')->value('reason'));

        $user->forceFill(['marketing_whatsapp_stopped_at' => null])->save();
        $this->assertSame('skipped', $journeys->process($this->step($user->fresh(), 'first_send', 'b')));
        $this->assertStringContainsString('250 pessoas', JourneySend::where('reference', 'b')->value('reason'));

        $this->snapshot('TIER_2K');
        app(WhatsAppService::class)->setRelationshipNumber(null);
        $this->assertSame('skipped', $journeys->process($this->step($user->fresh(), 'first_send', 'c')));
        $this->assertStringContainsString('número de relacionamento', JourneySend::where('reference', 'c')->value('reason'));

        app(WhatsAppService::class)->setRelationshipNumber('444');
        $this->assertSame('sent', $journeys->process($this->step($user->fresh(), 'first_send', 'd')));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/444/marketing_messages') && $r['template']['name'] === 'odsign_primeiro_envio');
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/222/'));

        // Já enviou um envelope: a dica do primeiro envio perde o sentido.
        Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Contrato', 'status' => 'sent', 'sent_at' => now()]);
        $this->assertSame('skipped', $journeys->process($this->step($user->fresh(), 'first_send', 'e')));
        $this->assertStringContainsString('já enviou', JourneySend::where('reference', 'e')->value('reason'));
    }

    public function test_marketing_waits_for_business_hours_the_monthly_cap_and_the_spacing(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        $user = $this->customer();
        app(MarketingConsent::class)->grant($user, ['whatsapp'], 'profile');
        $journeys = app(JourneyService::class);

        // Domingo ao meio-dia: vai para segunda às 10h de Brasília.
        Carbon::setTestNow('2026-11-22 15:00:00');
        $sunday = $this->step($user->fresh(), 'first_send', 'domingo');
        $this->assertSame('deferred', $journeys->process($sunday));
        $this->assertSame('2026-11-23 13:00:00', $sunday->fresh()->due_at->toDateTimeString());
        Carbon::setTestNow(self::TUESDAY);

        // Uma mensagem de marketing há 24 h: a próxima espera 72 h; a primeira conclusão (gatilho) espera só 24 h.
        $this->step($user, 'help_offer', 'antes', ['status' => 'sent', 'sent_at' => now()->subDay()->subMinute()]);
        $spaced = $this->step($user->fresh(), 'first_send', 'intervalo');
        $this->assertSame('deferred', $journeys->process($spaced));
        $this->assertTrue($spaced->fresh()->due_at->gte(now()->addDays(2)->subMinutes(2)));
        $envelope = Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Contrato', 'status' => 'completed', 'sent_at' => now()->subHours(5), 'completed_at' => now()->subHours(2)]);
        $this->assertSame('sent', $journeys->process($this->step($user->fresh(), 'first_completion', 'envelope:'.$envelope->id)));
        Http::assertSent(fn (HttpRequest $r) => ($r['template']['name'] ?? null) === 'odsign_primeira_conclusao' && $this->bodyParams($r) === ['Maria', '3 horas']);

        // Teto: 4 mensagens de marketing em 30 dias.
        $this->step($user, 'limit_warning', 'm1', ['status' => 'sent', 'sent_at' => now()->subDays(10)]);
        $this->step($user, 'limit_reached', 'm2', ['status' => 'sent', 'sent_at' => now()->subDays(20)]);
        Carbon::setTestNow(Carbon::parse(self::TUESDAY)->addDays(3));
        $capped = $this->step($user->fresh(), 'first_completion', 'envelope:teto');
        $this->assertSame('deferred', $journeys->process($capped));
        $this->assertTrue($capped->fresh()->due_at->gte(Carbon::parse(self::TUESDAY)->addDays(10)), 'libera quando a mais antiga sai da janela de 30 dias');
    }

    public function test_control_group_and_people_who_never_receive(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        $journeys = app(JourneyService::class);
        JourneyService::save(['control_pct' => 50]);
        $users = collect(range(1, 12))->map(fn ($i) => tap($this->customer(['phone' => '55119876543'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]), fn ($u) => app(MarketingConsent::class)->grant($u, ['whatsapp'], 'profile')));
        $results = $users->map(fn ($u) => $journeys->process($this->step($u->fresh(), 'first_send', 'c'.$u->id)));
        foreach ($users as $i => $u) {
            $this->assertSame((crc32($u->id.'|first_send') % 100) < 50 ? 'control' : 'sent', $results[$i]);
        }

        JourneyService::save(['control_pct' => 0]);
        $viewer = $this->customer(['role' => 'viewer']);
        $this->assertSame('skipped', $journeys->process($this->step($viewer, 'order_pending', 'sub:1:2h')));
        $foreign = $this->customer(['phone' => '+14155550100']);
        app(MarketingConsent::class)->grant($foreign, ['whatsapp'], 'profile');
        $this->assertSame('skipped', $journeys->process($this->step($foreign->fresh(), 'first_send', 'f')));
        $this->assertStringContainsString('brasileiros', JourneySend::where('reference', 'f')->value('reason'));
    }

    public function test_business_hours_and_national_holidays(): void
    {
        $this->assertTrue(BusinessHours::allowed(Carbon::parse('2026-11-17 12:00:00')));
        $this->assertFalse(BusinessHours::allowed(Carbon::parse('2026-11-17 22:30:00')), 'terça, 19h30 em Brasília');
        $this->assertSame('2026-11-18 13:00:00', BusinessHours::next(Carbon::parse('2026-11-17 22:30:00'))->toDateTimeString());
        $this->assertSame('2026-11-23 13:00:00', BusinessHours::next(Carbon::parse('2026-11-21 16:30:00'))->toDateTimeString(), 'sábado depois das 13h vai para segunda');
        $this->assertSame('2026-11-21 13:00:00', BusinessHours::next(Carbon::parse('2026-11-20 14:00:00'))->toDateTimeString(), 'Consciência Negra (20/11) vai para o sábado');
        $this->assertSame('2026-11-17 13:00:00', BusinessHours::next(Carbon::parse('2026-11-17 10:00:00'))->toDateTimeString(), 'antes das 9h vai para as 10h do mesmo dia');
        $holidays = BusinessHours::holidays(2027);
        foreach (['2027-02-08', '2027-02-09', '2027-03-26', '2027-05-27', '2027-11-20'] as $d) {
            $this->assertContains($d, $holidays);
        }
        $this->assertSame('2027-03-28', BusinessHours::easter(2027)->format('Y-m-d'));
    }

    public function test_usage_limits_and_pending_orders_are_discovered(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        // Catálogo dos testes: o Team mensal custa R$ 29,90, com 40 envelopes, 3 usuários e 20 WhatsApp.
        $plans = $this->testPlans();
        $user = $this->customer([], $plans['Starter']);
        $firma = app(JourneyService::class)->nextPlan($user->account->plan, 5);
        $this->assertSame(['Team', 29.9, 40], [$firma->name, (float) $firma->price, $firma->max_envelopes_month]);
        app(MarketingConsent::class)->grant($user, ['whatsapp'], 'profile');
        foreach (range(1, 4) as $i) {
            Envelope::withoutGlobalScopes()->forceCreate(['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => "Contrato {$i}", 'status' => 'sent', 'sent_at' => now()->subHours($i)]);
        }
        $journeys = app(JourneyService::class);
        $journeys->run();
        $warning = JourneySend::where('step', 'limit_warning')->first();
        $this->assertSame('month:2026-11', $warning->reference);
        $this->assertSame('sent', $warning->status);
        Http::assertSent(fn (HttpRequest $r) => ($r['template']['name'] ?? null) === 'odsign_limite_80' && $this->bodyParams($r) === ['Maria', '4', '5', 'Starter', 'R$ 29,90/mês', 'Team', '40 envelopes por mês']);
        $this->assertSame(route('settings.plan', ['plano' => $firma->id]), $warning->links[0]);

        // Pedido por Pix há 3 horas, ainda sem pagamento (mensagem da conta: sai sem aceite e fora do teto).
        $sub = Subscription::create(['account_id' => $user->account_id, 'plan_id' => $firma->id, 'status' => 'pending', 'value' => 29.9, 'billing_type' => 'PIX']);
        $sub->forceFill(['created_at' => now()->subHours(3)])->save();
        $journeys->run();
        $order = JourneySend::where('step', 'order_pending')->first();
        $this->assertSame("sub:{$sub->id}:2h", $order->reference);
        $this->assertSame('sent', $order->status);
        Http::assertSent(fn (HttpRequest $r) => ($r['template']['name'] ?? null) === 'odsign_pedido_pendente' && $this->bodyParams($r) === ['Maria', 'Team', 'R$ 29,90'] && str_contains($r->url(), '/444/messages'));

        // Plano ativado: recursos do novo plano.
        $user->account->update(['plan_id' => $firma->id]);
        $journeys->triggerAdmins($user->account->fresh(), 'plan_active', 'sub:'.$sub->id, null, true);
        Http::assertSent(fn (HttpRequest $r) => ($r['template']['name'] ?? null) === 'odsign_plano_ativo' && $this->bodyParams($r) === ['Maria', 'Team', '40 envelopes por mês, até 3 usuários e 20 envios por WhatsApp por mês']);
    }

    public function test_disabled_journeys_create_and_send_nothing(): void
    {
        $this->journeyReady();
        JourneyService::save(['enabled' => false]);
        $user = $this->customer();
        $this->assertNull(app(JourneyService::class)->trigger($user, 'welcome', 'signup', null, true));
        $this->assertSame(0, app(JourneyService::class)->run()['sent']);
        $this->assertSame(0, JourneySend::count());
    }

    // ---------------------------------------------------------------- respostas e retorno da Meta

    public function test_replying_sair_revokes_the_consent_and_confirms_from_the_same_number(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        $user = $this->customer();
        app(MarketingConsent::class)->grant($user, ['whatsapp', 'email'], 'profile');

        $this->signedPost($this->inbound(['id' => 'wamid.IN1', 'type' => 'text', 'text' => ['body' => 'Sair']]))->assertOk();
        $this->signedPost($this->inbound(['id' => 'wamid.IN1', 'type' => 'text', 'text' => ['body' => 'Sair']]))->assertOk(); // reentrega

        $this->assertNull($user->fresh()->marketing_whatsapp_at, 'número da Meta sem o 9 casa com o celular gravado com o 9');
        $this->assertNotNull($user->fresh()->marketing_whatsapp_stopped_at);
        $this->assertNotNull(SupportConversation::where('wa_id', '551187654321')->value('marketing_stopped_at'), 'a conversa do número também guarda o pedido');
        $this->assertNotNull($user->fresh()->marketing_email_at, 'o e-mail continua');
        $this->assertTrue(ConsentEvent::where('user_id', $user->id)->where('channel', 'whatsapp')->where('granted', false)->where('source', 'whatsapp')->exists());
        $this->assertSame(1, WhatsappReply::count());
        $this->assertSame('optout', WhatsappReply::first()->intent);
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/444/messages') && $r['type'] === 'text' && str_contains($r['text']['body'], 'não vai mais receber dicas e ofertas'));
        $this->assertTrue(MarketingConsent::isStop('Parar promoções'));
        $this->assertFalse(MarketingConsent::isStop('Quero sair do contrato'));
    }

    public function test_quick_replies_pause_marketing_notify_support_and_store_the_answer(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        Mail::fake();
        User::factory()->superadmin()->create(['email' => 'suporte@odsign.com.br']);
        $user = $this->customer();
        $message = WhatsappMessage::create(['action' => 'first_completion', 'to' => $user->phone, 'user_id' => $user->id, 'account_id' => $user->account_id, 'wamid' => 'wamid.OUT1', 'status' => 'delivered', 'template_name' => 'odsign_primeira_conclusao', 'language' => 'pt_BR']);
        $row = $this->step($user, 'first_completion', 'envelope:x', ['status' => 'sent', 'sent_at' => now(), 'whatsapp_message_id' => $message->id]);

        $this->signedPost($this->inbound(['id' => 'wamid.IN2', 'type' => 'button', 'button' => ['payload' => 'Tive dificuldade', 'text' => 'Tive dificuldade'], 'context' => ['id' => 'wamid.OUT1']]))->assertOk();

        $this->assertSame('Tive dificuldade', $row->fresh()->reply);
        $this->assertSame('negative', WhatsappReply::first()->intent);
        $this->assertSame($row->id, WhatsappReply::first()->journey_send_id);
        $this->assertTrue($user->fresh()->marketing_paused_until->gt(now()->addDays(6)));
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('suporte@odsign.com.br'));
        Http::assertSent(fn (HttpRequest $r) => ($r['type'] ?? null) === 'text' && str_contains($r['text']['body'], 'Sentimos muito'));

        // Pausado: o marketing seguinte espera os 7 dias.
        app(MarketingConsent::class)->grant($user->fresh(), ['whatsapp'], 'profile');
        $next = $this->step($user->fresh(), 'help_offer', 'depois');
        $this->assertSame('deferred', app(JourneyService::class)->process($next));
        $this->assertTrue($next->fresh()->due_at->gte(now()->addDays(6)));
    }

    public function test_stopping_offers_in_whatsapp_and_delivery_errors_are_respected(): void
    {
        $this->journeyReady();
        $this->fakeMeta();
        $user = $this->customer();
        app(MarketingConsent::class)->grant($user, ['whatsapp'], 'profile');

        $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'user_preferences', 'value' => ['user_preferences' => [['wa_id' => '551187654321', 'category' => 'marketing_messages', 'value' => 'stop', 'timestamp' => 1800000000]]]]]]]])->assertOk();
        $this->assertNull($user->fresh()->marketing_whatsapp_at);
        $this->assertTrue(ConsentEvent::where('user_id', $user->id)->where('source', 'meta')->exists());

        // 131049 (limite de marketing por pessoa): nova tentativa em 24 h. 131050 (parou as ofertas): tira o aceite.
        app(MarketingConsent::class)->grant($user->fresh(), ['whatsapp'], 'profile');
        $held = WhatsappMessage::create(['action' => 'first_send', 'to' => $user->phone, 'user_id' => $user->id, 'wamid' => 'wamid.F1', 'status' => 'accepted', 'template_name' => 'odsign_primeiro_envio', 'language' => 'pt_BR']);
        $retry = $this->step($user, 'first_send', 'r1', ['status' => 'sent', 'sent_at' => now(), 'whatsapp_message_id' => $held->id, 'attempts' => 1]);
        $stopped = WhatsappMessage::create(['action' => 'help_offer', 'to' => $user->phone, 'user_id' => $user->id, 'wamid' => 'wamid.F2', 'status' => 'accepted', 'template_name' => 'odsign_ajuda', 'language' => 'pt_BR']);
        $gone = $this->step($user, 'help_offer', 'r2', ['status' => 'sent', 'sent_at' => now(), 'whatsapp_message_id' => $stopped->id, 'attempts' => 1]);
        $status = fn (string $id, int $code) => ['id' => $id, 'status' => 'failed', 'timestamp' => '1800000000', 'errors' => [['code' => $code, 'title' => 'falhou']]];
        $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [$status('wamid.F1', 131049), $status('wamid.F2', 131050)]]]]]]])->assertOk();

        $this->assertSame('scheduled', $retry->fresh()->status);
        $this->assertTrue($retry->fresh()->due_at->gte(now()->addDay()->subMinute()));
        $this->assertSame('failed', $gone->fresh()->status);
        $this->assertNull($user->fresh()->marketing_whatsapp_at);
        $this->assertTrue(ConsentEvent::where('user_id', $user->id)->where('source', 'delivery')->exists());

        // Retomou as ofertas no próprio WhatsApp: volta a receber (sem virar aceite).
        $this->signedPost(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'user_preferences', 'value' => ['user_preferences' => [['wa_id' => '551187654321', 'category' => 'marketing_messages', 'value' => 'resume', 'timestamp' => 1800000100]]]]]]]])->assertOk();
        $this->assertNull($user->fresh()->marketing_whatsapp_stopped_at);
        $this->assertNull($user->fresh()->marketing_whatsapp_at);
        $this->assertTrue(app(MarketingConsent::class)->active($user->fresh(), 'whatsapp'));
        $this->assertTrue(ConsentEvent::where('user_id', $user->id)->where('source', 'meta')->where('granted', true)->exists());
    }

    public function test_tracking_link_counts_the_click_and_redirects_with_utm(): void
    {
        $user = $this->customer();
        $row = $this->step($user, 'help_offer', 'link', ['status' => 'sent', 'code' => 'ABCDEFGHIJ', 'links' => ['https://docs.odsign.com.br/primeiros-passos/primeiro-envelope']]);

        $this->get('/w/ABCDEFGHIJ0')->assertRedirect('https://docs.odsign.com.br/primeiros-passos/primeiro-envelope?utm_source=whatsapp&utm_medium=mensagem&utm_campaign=help_offer');
        $this->get('/w/ABCDEFGHIJ0');
        $this->assertSame(2, $row->fresh()->clicks);
        $this->assertNotNull($row->fresh()->clicked_at);
        $this->get('/w/ABCDEFGHIJ7')->assertRedirect(route('home'));
        $this->get('/w/naoexiste0')->assertRedirect(route('home'));
    }

    public function test_superadmin_sees_and_saves_the_journeys_and_picks_the_relationship_number(): void
    {
        $this->journeyReady();
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.whatsapp.index', ['tab' => 'journeys']))->assertOk()
            ->assertInertia(fn ($p) => $p->where('journeys.settings.enabled', true)->where('journeys.portfolio_limit', 2000)->where('journeys.number.id', '444')->has('journeys.steps', 14)->has('journeys.templates', 14)->where('journeys.stopped', 0)->where('journeys.lead_stopped', 0));

        $this->put(route('superadmin.whatsapp.journeys.update'), ['enabled' => false, 'budget' => 150, 'cost_marketing' => 0.33, 'cost_utility' => 0.04, 'control_pct' => 10, 'review_url' => '', 'support_hours' => 'dias úteis, das 8h às 17h'])->assertSessionHas('success');
        $this->assertFalse(JourneyService::settings()['enabled']);
        $this->assertSame(150.0, JourneyService::settings()['budget']);

        $this->post(route('superadmin.whatsapp.numbers.relationship', '222'))->assertSessionHas('success');
        $this->assertSame('222', app(WhatsAppService::class)->relationshipNumberId());
        $this->post(route('superadmin.whatsapp.numbers.relationship', '999'))->assertNotFound();
        $this->delete(route('superadmin.whatsapp.numbers.relationship.clear'))->assertSessionHas('success');
        $this->assertNull(app(WhatsAppService::class)->relationshipNumberId());
    }
}

<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Folder;
use App\Models\Integration;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\WhatsappAction;
use App\Models\WhatsappTemplate;
use App\Services\Ai\DocumentReader;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\Totp;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Firebase\FirebaseMirror;
use App\Services\IntegrationConfigurator;
use App\Services\Mobile\AppVersions;
use App\Services\Notifications\NotificationCenter;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesFirebase;
use Tests\Concerns\LoginHelpers;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Respostas reais da API do app do celular, conferidas e, com MOBILE_FIXTURES_OUT=<pasta>, gravadas como os JSON que os
 * testes do ODSignCore (ios/ODSignCore/Tests) decodificam. Mudou um formato aqui: rode com a variável e atualize as
 * fixtures (ver ios/README.md).
 */
class MobileAppFixturesTest extends TestCase
{
    use FakesFirebase, LoginHelpers, TestPlans;

    protected array $written = [];

    protected function save(string $name, TestResponse $response): array
    {
        $json = $response->json();
        $this->assertIsArray($json);
        if ($dir = getenv('MOBILE_FIXTURES_OUT')) {
            @mkdir($dir, 0777, true);
            file_put_contents(rtrim($dir, '/')."/{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->written[] = $name;
        }

        return $json;
    }

    public function test_api_shapes_for_the_ios_app(): void
    {
        $sender = User::factory()->create(['name' => 'Carla Dias', 'email' => 'carla@empresa.test']);
        // Conta com limite de envelopes: o Início mostra o uso do mês (sem o nome do plano).
        $sender->account->update(['plan_id' => $this->testPlans()['Team']->id]);
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id, 'name' => 'Bruno Lima', 'email' => 'bruno@empresa.test']);
        [$token, $plain] = ApiToken::issue($sender, 'App do celular (iPhone)', 'device');
        UserDevice::create(['user_id' => $sender->id, 'api_token_id' => $token->id, 'name' => 'iPhone']);
        $this->withHeaders(['Authorization' => "Bearer {$plain}", 'Accept' => 'application/json']);

        $created = $this->post('/api/app/envelopes', [
            'subject' => 'Contrato de locação',
            'message' => 'Segue o contrato para assinatura.',
            'signing_order' => '1',
            'files' => [$this->fixturePdf()],
            'recipients' => [
                ['name' => 'Bruno Lima', 'email' => 'bruno@empresa.test', 'channel' => 'email', 'auth_method' => 'signature'],
                ['name' => 'Ana Souza', 'email' => 'ana@externo.test', 'phone' => '+55 11 98765-4321', 'channel' => 'whatsapp', 'auth_method' => 'link', 'require_tax_id' => '1'],
                ['name' => 'Diego Alves', 'email' => 'diego@externo.test', 'type' => 'cc'],
            ],
        ]);
        if ($created->status() === 422) {
            // WhatsApp não configurado no ambiente de teste: a Ana recebe por e-mail.
            $created = $this->post('/api/app/envelopes', [
                'subject' => 'Contrato de locação',
                'message' => 'Segue o contrato para assinatura.',
                'signing_order' => '1',
                'files' => [$this->fixturePdf()],
                'recipients' => [
                    ['name' => 'Bruno Lima', 'email' => 'bruno@empresa.test', 'channel' => 'email', 'auth_method' => 'signature'],
                    ['name' => 'Ana Souza', 'email' => 'ana@externo.test', 'phone' => '+55 11 98765-4321', 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => '1'],
                    ['name' => 'Diego Alves', 'email' => 'diego@externo.test', 'type' => 'cc'],
                ],
            ]);
        }
        $detail = $this->save('envelope-detail', $created->assertCreated());
        $id = $detail['data']['id'];
        $this->assertSame(['manage', 'send', 'resend', 'void', 'sign', 'audit'], array_keys($detail['data']['permissions']));

        $this->save('me', $this->getJson('/api/app/me')->assertOk());
        $this->save('home', $this->getJson('/api/app/home')->assertOk());
        $this->save('envelopes', $this->getJson('/api/app/envelopes?filter=all')->assertOk());
        $this->save('audit-events', $this->getJson("/api/app/envelopes/{$id}/audit-events")->assertOk());
        $this->save('sign-unavailable', $this->postJson("/api/app/envelopes/{$id}/sign")->assertNotFound());
        $this->save('validation-error', $this->postJson("/api/app/envelopes/{$id}/void", [])->assertStatus(422));

        app(NotificationCenter::class)->send($sender, 'envelope.signed', ['envelope' => 'Contrato de locação', 'actor' => 'Bruno Lima', 'pending' => ['Ana Souza']], 'envelope', $id);
        app(NotificationCenter::class)->send($sender, 'envelope.viewed', ['envelope' => 'Contrato de locação', 'actor' => 'Ana Souza'], 'envelope', $id);
        $this->save('notifications', $this->getJson('/api/app/notifications')->assertOk());
        $this->save('device', $this->putJson('/api/app/device', ['push_token' => str_repeat('a1', 32), 'push_environment' => 'production'])->assertOk());
        $this->save('recipients', $this->getJson('/api/app/recipients')->assertOk());
        $this->save('account-deletion', $this->postJson('/api/app/account-deletion')->assertOk());

        // O menu e as Configurações do site no app (16/12/2026).
        Tenant::set($sender->account_id);
        $service = app(EnvelopeService::class);
        Folder::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Clientes']);
        $tpl = $service->createDraft($sender, template: true);
        $tpl->update(['template_name' => 'Contrato padrão', 'template_description' => 'Prestação de serviços', 'subject' => 'Contrato padrão']);
        $service->addDocument($tpl, $this->fixturePdf());
        $service->syncRecipients($tpl, [['type' => 'signer', 'role_name' => 'Cliente', 'name' => null, 'email' => null, 'routing_order' => 1, 'auth_method' => 'link']], false);
        Contact::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Bruno Lima', 'email' => 'bruno@cliente.test', 'phone' => '5511987654321', 'company' => 'Grupo Vértice']);
        $this->save('profile', $this->getJson('/api/app/profile')->assertOk());
        $this->save('two-factor-setup', $this->postJson('/api/app/two-factor/totp')->assertOk());
        $this->save('folders', $this->getJson('/api/app/folders')->assertOk());
        $this->save('templates', $this->getJson('/api/app/templates')->assertOk());
        $this->save('template', $this->getJson("/api/app/templates/{$tpl->id}")->assertOk());
        $this->save('contacts', $this->getJson('/api/app/contacts')->assertOk());
        $this->save('reports', $this->getJson('/api/app/reports?days=7')->assertOk());

        $this->assertNotSame($colleague->id, $sender->id);
        if (getenv('MOBILE_FIXTURES_OUT')) {
            $this->assertCount(18, $this->written);
        }
    }

    /** Relatórios de quem ainda não enviou nada: a taxa de conclusão e o tempo médio vêm nulos. */
    public function test_report_without_envelopes(): void
    {
        $user = User::factory()->create();
        $user->account->update(['plan_id' => $this->testPlans()['Team']->id]);
        [, $plain] = ApiToken::issue($user, 'App do celular (iPhone)', 'device');
        $report = $this->save('reports-empty', $this->withToken($plain)->getJson('/api/app/reports?days=7')->assertOk());
        $this->assertSame(0, $report['data']['totals']['sent']);
        $this->assertNull($report['data']['totals']['completion_rate']);
        $this->assertNull($report['data']['totals']['avg_hours']);
    }

    /** App abaixo da versão mínima: o `update` diz que é o caso de atualizar, e não de conta parada. */
    public function test_app_below_the_minimum_version(): void
    {
        app(AppVersions::class)->setMinimum('ios', '9.0.0');
        $refused = $this->save('update-required', $this->getJson('/api/app/auth/options?platform=ios', ['User-Agent' => 'ODSign-iOS/1.5.0 (150; iOS 26.1)'])->assertForbidden());
        $this->assertSame('inactive', $refused['code']);
        $this->assertTrue($refused['update']);
    }

    /** Preencher com IA: a leitura dos documentos do envelope em montagem, com a Anthropic trocada por um leitor falso. */
    public function test_ai_reading_shape(): void
    {
        Feature::where('key', 'envelopes.ai_recipients')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        Integration::create(['type' => 'anthropic', 'active' => true, 'credentials' => ['api_key' => 'sk-ant-teste']]);
        $this->mock(DocumentReader::class)->shouldReceive('read')->once()->andReturn(['model' => 'claude-haiku-5-5', 'input_tokens' => 4000, 'output_tokens' => 600, 'data' => [
            'document_type' => 'Contrato de locação residencial',
            'signers' => [
                ['name' => 'Maria da Silva', 'tax_id' => '529.982.247-25', 'email' => 'maria@exemplo.test', 'phone' => '(11) 99876-5432', 'roles' => ['lessor'], 'role_label' => null, 'represents' => 'Imobiliária Aurora', 'reason' => 'Locadora na qualificação (pág. 1) e assina na pág. 3', 'page' => 1, 'excerpt' => 'MARIA DA SILVA, brasileira, CPF 529.982.247-25', 'low_confidence' => []],
                ['name' => 'João Souza', 'tax_id' => '111.111.111-12', 'email' => null, 'phone' => null, 'roles' => ['lessee', 'other'], 'role_label' => 'Morador', 'represents' => null, 'reason' => 'Locatário', 'page' => null, 'excerpt' => null, 'low_confidence' => ['name']],
                ['name' => null, 'tax_id' => null, 'email' => null, 'phone' => null, 'roles' => ['witness'], 'role_label' => null, 'represents' => null, 'reason' => 'Testemunha 1 sem nome no documento', 'page' => 3, 'excerpt' => null, 'low_confidence' => []],
            ],
            'mentioned' => [['name' => 'Dr. Carlos Lima', 'reason' => 'Advogado da locadora, não assina']],
        ]]);
        $user = User::factory()->create();
        Contact::create(['account_id' => $user->account_id, 'name' => 'Maria da Silva', 'email' => 'maria@exemplo.test', 'phone' => '5511998765432', 'tax_id' => '52998224725']);
        [, $plain] = ApiToken::issue($user, 'App do celular (iPhone)', 'device');
        $reading = $this->save('ai-reading', $this->withToken($plain)->postJson('/api/app/ai-readings', ['files' => [$this->fixturePdf()]])->assertCreated());
        $this->assertSame(['id', 'status', 'document_type', 'recipients', 'omitted', 'mentioned', 'error', 'finished_at'], array_keys($reading['data']));
        $this->assertSame('done', $reading['data']['status']);
    }

    /** WhatsApp ligado com a ação da verificação em duas etapas pronta e a Meta falsa (nunca chamada de verdade). */
    protected function whatsappTwoFactorReady(string ...$more): void
    {
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => 'segredo', 'verify_token' => 'v', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        $t = WhatsappTemplate::create(['meta_id' => '9001', 'name' => 'odsign_codigo', 'language' => 'pt_BR', 'category' => 'AUTHENTICATION', 'status' => 'APPROVED', 'components' => [
            ['type' => 'BODY', 'text' => '*{{1}}* é seu código de verificação. Para sua segurança, não o compartilhe.'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Copiar código', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]],
        ]]);
        foreach (['two_factor_code', ...$more] as $action) {
            WhatsappAction::create(['action' => $action, 'whatsapp_template_id' => $t->id, 'active' => true, 'mapping' => TemplateSchema::autoMapping($t, WhatsAppActions::get($action)['variables'])]);
        }
        app(WhatsAppService::class)->forget();
        $n = 0;
        Http::fake(['graph.facebook.com/*' => function () use (&$n) {
            $n++;

            return Http::response(['messaging_product' => 'whatsapp', 'contacts' => [['input' => '+5511987654321', 'wa_id' => '5511987654321']], 'messages' => [['id' => "wamid.FIXTURE{$n}"]]]);
        }]);
    }

    /** Login, cadastro e nova senha nas telas do app (docs/modulos/app-login.md). */
    public function test_auth_shapes_for_the_apps(): void
    {
        $this->signupReady();
        $this->withHeaders(['Accept' => 'application/json']);
        $this->save('auth-options', $this->getJson('/api/app/auth/options?platform=ios')->assertOk());
        User::factory()->create(['name' => 'Carla Dias', 'email' => 'carla@empresa.test']);
        $this->save('auth-signed-in', $this->postJson('/api/app/auth/login', ['email' => 'carla@empresa.test', 'password' => 'password', 'device' => ['platform' => 'ios', 'name' => 'iPhone']])->assertOk());
        $this->save('auth-invalid', $this->postJson('/api/app/auth/login', ['email' => 'carla@empresa.test', 'password' => 'errada'])->assertStatus(422));
        $this->save('password-code', $this->postJson('/api/app/auth/password/code', ['email' => 'carla@empresa.test'])->assertOk());
        $this->save('signup-exists', $this->postJson('/api/app/signup', ['email' => 'carla@empresa.test'])->assertStatus(422));
        $start = $this->save('signup-start', $this->postJson('/api/app/signup', ['email' => 'bia@empresa.test'])->assertOk());
        $this->save('signup-code', $this->postJson('/api/app/signup/details', ['signup' => $start['signup'], 'first_name' => 'Bia', 'last_name' => 'Souza', 'password' => '123456'])->assertOk());
        $this->save('signup-expired', $this->postJson('/api/app/signup/verify', ['signup' => 'vencido', 'code' => '123456'])->assertStatus(422));
        // Verificação em duas etapas ativa: o login devolve o desafio (403, code two_factor) em vez do token.
        User::factory()->create(['name' => 'Davi Lima', 'email' => 'davi@empresa.test', 'two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []]);
        $this->save('auth-two-factor', $this->postJson('/api/app/auth/login', ['email' => 'davi@empresa.test', 'password' => 'password'])->assertForbidden());
        // Pelo WhatsApp (11/12/2026): o código sai com o desafio (method whatsapp, phone, resend_in) e o Reenviar devolve
        // o envio.
        $this->whatsappTwoFactorReady('login_code');
        User::factory()->create(['name' => 'Elisa Rocha', 'email' => 'elisa@empresa.test', 'phone' => '5511987654321', 'phone_verified_at' => now(), 'two_factor_method' => 'whatsapp', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []]);
        $whatsapp = $this->save('auth-two-factor-whatsapp', $this->postJson('/api/app/auth/login', ['email' => 'elisa@empresa.test', 'password' => 'password'])->assertForbidden());
        $this->travel(61)->seconds();
        $this->save('two-factor-whatsapp-sent', $this->postJson('/api/app/auth/two-factor/whatsapp', ['challenge' => $whatsapp['challenge']])->assertOk());
        // Entrar com o celular (24/12/2026): os canais nas opções, o envio do código (igual com e sem conta) e o código recusado.
        app(FeatureManager::class)->sync();
        Feature::where('key', PhoneLogin::FEATURE)->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->smsReady(['login_code']);
        $this->save('auth-options-phone', $this->getJson('/api/app/auth/options?platform=ios')->assertOk());
        $this->save('auth-phone-code', $this->postJson('/api/app/auth/phone/code', ['phone' => '+5511987654321', 'channel' => 'whatsapp'])->assertOk());
        $this->save('auth-phone-invalid', $this->postJson('/api/app/auth/phone/verify', ['phone' => '+5511987654321', 'code' => '000000'])->assertStatus(422));
        if (getenv('MOBILE_FIXTURES_OUT')) {
            $this->assertCount(14, $this->written);
        }
    }

    /** Sessão do Firebase nos apps (Fase 3, docs/integracoes/firebase-auth.md): as respostas que os apps novos leem. */
    public function test_firebase_session_shapes_for_the_apps(): void
    {
        $this->fakeFirebase();
        $this->withHeaders(['Accept' => 'application/json', FirebaseDeviceSessions::CAPABLE => 'firebase']);
        $user = User::factory()->create(['name' => 'Fábio Nunes', 'email' => 'fabio@empresa.test', 'role' => 'admin']);
        $this->artisan('firebase:import-users', ['--user' => $user->id])->assertSuccessful();
        app(FirebaseMirror::class)->turn(true);
        FeatureOverride::create(['feature_key' => 'auth.firebase.apps', 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => true]);
        app(FeatureManager::class)->flush();

        $login = $this->save('auth-signed-in-firebase', $this->postJson('/api/app/auth/login', ['email' => 'fabio@empresa.test', 'password' => 'password', 'device' => ['platform' => 'ios', 'name' => 'iPhone']])->assertOk());
        $auth = ['Authorization' => 'Bearer '.$login['token']];
        $this->save('firebase-session-required', $this->getJson('/api/app/me', $auth)->assertUnauthorized());
        $this->save('me-firebase', $this->getJson('/api/app/me', $auth + [FirebaseDeviceSessions::TOKEN => $login['firebase']['id_token']])->assertOk());
        $this->save('firebase-refreshed', $this->postJson('/api/app/auth/firebase/refresh', ['refresh_token' => $login['firebase']['refresh_token']], $auth)->assertOk());
        // Aparelho já conectado, com o token sozinho: o /me diz available e o app liga a sessão sem a senha.
        $old = $this->postJson('/api/app/auth/login', ['email' => 'fabio@empresa.test', 'password' => 'password', 'device' => ['platform' => 'ios']], [FirebaseDeviceSessions::CAPABLE => ''])->assertOk();
        ApiToken::where('token_hash', hash('sha256', $old['token']))->update(['firebase_uid' => null]);
        $this->save('firebase-session-active', $this->postJson('/api/app/auth/firebase/session', [], ['Authorization' => 'Bearer '.$old['token']])->assertOk());
        // Funcionalidade desligada: a renovação desfaz o vínculo.
        FeatureOverride::where('feature_key', 'auth.firebase.apps')->update(['enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->save('firebase-legacy', $this->postJson('/api/app/auth/firebase/refresh', ['refresh_token' => $login['firebase']['refresh_token']], $auth)->assertOk());
        if (getenv('MOBILE_FIXTURES_OUT')) {
            $this->assertCount(6, $this->written);
        }
    }
}

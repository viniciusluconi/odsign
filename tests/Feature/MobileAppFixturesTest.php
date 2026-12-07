<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\Totp;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Testing\TestResponse;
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
    use LoginHelpers, TestPlans;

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

        $this->assertNotSame($colleague->id, $sender->id);
        if (getenv('MOBILE_FIXTURES_OUT')) {
            $this->assertCount(11, $this->written);
        }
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
        if (getenv('MOBILE_FIXTURES_OUT')) {
            $this->assertCount(9, $this->written);
        }
    }
}

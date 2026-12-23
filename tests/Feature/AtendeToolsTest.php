<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Plan;
use App\Models\User;
use App\Services\Support\AtendeIdentity;
use App\Services\Support\SupportAtende;
use App\Services\Support\SupportChat;
use App\Services\Support\SupportTools;
use App\Support\Tenant;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Ferramentas do assistente do atendimento no Libredesk: nascem desligadas, agem só como a pessoa identificada pelos
 * cabeçalhos do Libredesk (login assinado no app ou código no e-mail), plano e cobrança só para o administrador, ações
 * de plano só depois da prévia e envelopes só depois do aviso do Acordo.
 */
class AtendeToolsTest extends TestCase
{
    protected const TOKEN = 'token-do-atendimento';

    protected function turnOn(?string $envelopesFrom = '2020-01-01', array $more = []): void
    {
        Integration::updateOrCreate(['type' => SupportAtende::TYPE], ['active' => true, 'credentials' => ['token_hash' => hash('sha256', self::TOKEN), 'envelopes_from' => $envelopesFrom] + $more]);
    }

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, string>  $contact
     */
    protected function tool(string $name, array $args = [], array $contact = ['id' => '41', 'type' => 'visitor'], string $token = self::TOKEN): TestResponse
    {
        $headers = array_filter([
            'X-Libredesk-Contact-Id' => $contact['id'] ?? null,
            'X-Libredesk-Contact-Type' => $contact['type'] ?? null,
            'X-Libredesk-Contact-External-Id' => $contact['external'] ?? null,
            'X-Libredesk-Conversation-UUID' => 'conversa-1',
        ]);

        return $this->withToken($token)->withHeaders($headers)->postJson('/api/atende/ferramentas/'.$name, $args);
    }

    /** @return array<string, mixed> */
    protected function ok(string $name, array $args = [], array $contact = ['id' => '41', 'type' => 'visitor']): array
    {
        $response = $this->tool($name, $args, $contact)->assertOk();
        $this->assertTrue($response->json('ok'), (string) $response->json('erro'));

        return $response->json('resultado');
    }

    /** Identifica o contato 41 pelo código no e-mail e devolve o código usado. */
    protected function identify(User $user, string $contact = '41'): void
    {
        Mail::fake();
        $this->ok('odsign_identificar_pessoa', ['email' => strtoupper($user->email)], ['id' => $contact, 'type' => 'visitor']);
        $code = null;
        Mail::assertSent(EnvelopeNotification::class, function (EnvelopeNotification $m) use (&$code, $user) {
            $code = $m->code;

            return $m->hasTo($user->email);
        });
        $this->ok('odsign_confirmar_codigo', ['codigo' => (string) $code], ['id' => $contact, 'type' => 'visitor']);
    }

    protected function appContact(User $user): array
    {
        return ['id' => '77', 'type' => 'contact', 'external' => AtendeIdentity::externalIdFor($user)];
    }

    public function test_it_does_not_exist_until_turned_on_and_needs_the_token(): void
    {
        $this->withToken(self::TOKEN)->getJson('/api/atende/ferramentas')->assertNotFound();
        $this->turnOn();
        $this->withToken('outro')->getJson('/api/atende/ferramentas')->assertUnauthorized();
        $tools = $this->withToken(self::TOKEN)->getJson('/api/atende/ferramentas')->assertOk()->json('ferramentas');
        $this->assertSame(SupportTools::names(), array_column($tools, 'name'));
        $this->tool('apagar_conta')->assertNotFound();
    }

    public function test_account_tools_need_an_identified_person_and_plans_do_not(): void
    {
        $this->turnOn();
        $this->tool('odsign_resumo_da_conta')->assertOk()->assertJsonPath('ok', false)->assertJsonPath('identificacao_necessaria', true);
        $this->tool('odsign_resumo_da_conta', contact: [])->assertOk()->assertJsonPath('ok', false);
        $this->assertArrayHasKey('planos', $this->ok('odsign_planos_disponiveis'));
    }

    public function test_the_email_code_identifies_and_never_reveals_who_has_an_account(): void
    {
        $this->turnOn();
        $user = User::factory()->create();
        Mail::fake();
        $unknown = $this->ok('odsign_identificar_pessoa', ['email' => 'ninguem@teste.test']);
        Mail::assertNothingSent();
        $this->tool('odsign_confirmar_codigo', ['codigo' => '123456'])->assertJsonPath('ok', false);

        $this->identify($user);
        $this->ok('odsign_esquecer_identidade');
        $this->tool('odsign_resumo_da_conta')->assertJsonPath('identificacao_necessaria', true);

        $this->identify($user);
        $summary = $this->ok('odsign_resumo_da_conta');
        $this->assertSame($user->email, $summary['usuario']['email']);
        // Outro contato do Libredesk não herda a identificação.
        $this->tool('odsign_resumo_da_conta', contact: ['id' => '42', 'type' => 'visitor'])->assertJsonPath('identificacao_necessaria', true);
    }

    public function test_a_wrong_code_three_times_cancels_it(): void
    {
        $this->turnOn();
        $user = User::factory()->create();
        Mail::fake();
        $this->ok('odsign_identificar_pessoa', ['email' => $user->email]);
        foreach (range(1, 3) as $_) {
            $this->tool('odsign_confirmar_codigo', ['codigo' => '000000'])->assertJsonPath('ok', false);
        }
        $this->assertStringContainsString('cancelado', $this->tool('odsign_confirmar_codigo', ['codigo' => '000000'])->json('erro'));
    }

    public function test_superadmin_and_two_factor_people_do_not_get_the_code_but_the_app_login_works(): void
    {
        $this->turnOn();
        $twoFactor = User::factory()->create();
        $twoFactor->forceFill(['two_factor_confirmed_at' => now()])->save();
        Mail::fake();
        foreach ([User::factory()->superadmin()->create(), $twoFactor] as $user) {
            $this->ok('odsign_identificar_pessoa', ['email' => $user->email]);
        }
        Mail::assertNothingSent();

        $this->assertSame($twoFactor->email, $this->ok('odsign_resumo_da_conta', contact: $this->appContact($twoFactor))['usuario']['email']);
        // O id externo sem a assinatura do ODSign (um contato criado à mão no Libredesk) não identifica ninguém.
        $forged = ['id' => '77', 'type' => 'contact', 'external' => 'ods-'.$twoFactor->id.'.'.str_repeat('0', 32)];
        $this->tool('odsign_resumo_da_conta', contact: $forged)->assertJsonPath('identificacao_necessaria', true);
        // A assinatura vale só para contatos identificados pelo JWT, não para visitantes.
        $this->tool('odsign_resumo_da_conta', contact: ['type' => 'visitor'] + $this->appContact($twoFactor))->assertJsonPath('identificacao_necessaria', true);
    }

    /** O caso de 23/12/2026: o dono, logado como Superadmin, confirmava o código de outro usuário e seguia sem identificação. */
    public function test_the_code_identifies_who_opened_the_chat_with_a_team_login(): void
    {
        $this->turnOn();
        $team = $this->appContact(User::factory()->superadmin()->create());
        $this->assertStringContainsString('Superadmin', (string) $this->tool('odsign_resumo_da_conta', contact: $team)->assertJsonPath('identificacao_necessaria', true)->json('erro'));

        $customer = User::factory()->create();
        Mail::fake();
        $this->ok('odsign_identificar_pessoa', ['email' => $customer->email], $team);
        $code = null;
        Mail::assertSent(EnvelopeNotification::class, function (EnvelopeNotification $m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $this->ok('odsign_confirmar_codigo', ['codigo' => (string) $code], $team);
        $this->assertSame($customer->email, $this->ok('odsign_resumo_da_conta', contact: $team)['usuario']['email']);
        $this->ok('odsign_esquecer_identidade', contact: $team);
        $this->tool('odsign_resumo_da_conta', contact: $team)->assertJsonPath('identificacao_necessaria', true);
    }

    public function test_the_app_login_is_never_mixed_with_the_code_of_another_account(): void
    {
        $this->turnOn();
        [$logged, $other] = [User::factory()->create(), User::factory()->create()];
        Mail::fake();
        foreach ([['odsign_identificar_pessoa', ['email' => $other->email]], ['odsign_confirmar_codigo', ['codigo' => '123456']]] as [$tool, $args]) {
            $this->assertStringContainsString('já está identificada pelo login no app', (string) $this->tool($tool, $args, $this->appContact($logged))->assertJsonPath('ok', false)->json('erro'));
        }
        Mail::assertNothingSent();
        $this->assertSame($logged->email, $this->ok('odsign_resumo_da_conta', contact: $this->appContact($logged))['usuario']['email']);
    }

    public function test_billing_is_only_for_administrators(): void
    {
        $this->turnOn();
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);

        $this->assertSame([], $this->ok('odsign_cobrancas', contact: $this->appContact($admin))['cobrancas']);
        foreach (['odsign_cobrancas', 'odsign_cancelar_plano', 'odsign_desfazer_cancelamento'] as $tool) {
            $this->assertStringContainsString('administrador', (string) $this->tool($tool, contact: $this->appContact($sender))->json('erro'));
        }
        $this->assertContains($admin->name, $this->ok('odsign_resumo_da_conta', contact: $this->appContact($sender))['conta']['administradores']);
    }

    public function test_plan_changes_never_take_card_data_and_need_the_preview(): void
    {
        $this->turnOn();
        $admin = User::factory()->create();
        $plan = Plan::factory()->create(['price' => 69, 'active' => true, 'is_public' => true, 'purchasable' => true]);
        config(['services.asaas.key' => 'chave-de-teste']);

        $card = $this->tool('odsign_alterar_plano', ['plano_id' => (string) $plan->id, 'forma_de_pagamento' => 'cartao'], $this->appContact($admin))->json();
        if ($card['ok']) {
            $this->assertStringContainsString('plano='.$plan->id, $card['resultado']['link_para_pagar']);
        }
        // Sem prévia, código inventado não faz nada.
        $this->assertFalse($this->tool('odsign_cancelar_plano', ['codigo_da_previa' => 'ABC123'], $this->appContact($admin))->json('ok'));
        $this->assertFalse($this->tool('odsign_confirmar', [], $this->appContact($admin))->json('ok'));
    }

    public function test_the_password_link_goes_only_to_the_person_and_waits_a_minute(): void
    {
        $this->turnOn();
        $user = User::factory()->create();
        Mail::fake();
        $result = $this->ok('odsign_enviar_link_de_senha', contact: $this->appContact($user));
        $this->assertSame($user->email, $result['enviado_para']);
        $this->assertFalse($this->tool('odsign_enviar_link_de_senha', contact: $this->appContact($user))->json('ok'));
    }

    public function test_envelopes_stay_closed_until_the_end_of_the_notice(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::where('sender_id', $sender->id)->latest()->latest('id')->first();
        auth()->logout();
        Tenant::clear();

        foreach ([null, now()->addDays(2)->toDateString()] as $from) {
            $this->turnOn($from);
            foreach (SupportTools::ENVELOPE_TOOLS as $name) {
                $this->assertStringContainsString('ainda não está disponível', (string) $this->tool($name, ['envelope_id' => $envelope->id, 'tipo' => 'seal'], $this->appContact($sender))->json('erro'));
            }
        }
        $this->turnOn();
        $found = $this->ok('odsign_buscar_envelopes', contact: $this->appContact($sender))['envelopes'];
        $this->assertSame($envelope->id, $found[0]['id']);
        // Outra conta não vê o envelope.
        $other = User::factory()->create();
        $this->assertFalse($this->tool('odsign_ver_envelope', ['envelope_id' => $envelope->id], $this->appContact($other))->json('ok'));
    }

    public function test_the_app_chat_carries_a_signed_login_only_when_configured(): void
    {
        $user = User::factory()->create();
        $this->assertNull(SupportChat::for($user));
        $this->turnOn(null, ['url' => 'https://atende.teste', 'inbox_uuid' => '7f1c2c4e-1111-4a3b-9c1d-123456789abc', 'widget_secret' => 'segredo']);
        $chat = SupportChat::for($user);
        $this->assertSame('https://atende.teste', $chat['baseURL']);
        [, $payload] = explode('.', $chat['userJWT']);
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $this->assertSame(AtendeIdentity::externalIdFor($user), $claims['external_user_id']);
        // O Superadmin vê o chat, mas as ferramentas da conta não agem como ele.
        $superadmin = User::factory()->superadmin()->create();
        $this->assertNotNull(SupportChat::for($superadmin));
        $this->tool('odsign_resumo_da_conta', contact: $this->appContact($superadmin))->assertJsonPath('identificacao_necessaria', true);

        $this->actingAs($user)->get(route('home'))->assertOk();
    }
}

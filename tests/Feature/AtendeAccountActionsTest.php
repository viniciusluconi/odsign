<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Webhook;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BillsWithAsaas;
use Tests\Concerns\CallsAtendeTools;
use Tests\TestCase;

/** Plano, cobrança, usuários e webhooks pelo assistente do atendimento: só o administrador, e nada muda sem a confirmação. */
class AtendeAccountActionsTest extends TestCase
{
    use BillsWithAsaas, CallsAtendeTools;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->billing();
        $this->admin = $this->customer();
        $this->atendeOn();
    }

    protected function planName(): string
    {
        return $this->admin->account->fresh()->plan->name;
    }

    public function test_a_bigger_plan_makes_the_charge_and_starts_only_when_paid(): void
    {
        $args = ['plano_id' => (string) $this->plans['Team']->id, 'forma_de_pagamento' => 'boleto'];
        $done = $this->confirms($this->admin, 'odsign_alterar_plano', $args, function (array $preview) {
            $this->assertStringContainsString('não são descontados', $preview['quando_muda']);
            $this->assertSame(0, Subscription::where('account_id', $this->admin->account_id)->where('status', 'pending')->count());
        });
        $this->assertNotEmpty($done['linha_digitavel_do_boleto'] ?? $done['link_da_fatura']);
        $this->assertSame('Starter', $this->planName());
        $order = Subscription::where('account_id', $this->admin->account_id)->where('status', 'pending')->sole();
        $this->asaas->pay($this->firstCharge($order->id));
        $this->deliver();
        $this->assertSame('Team', $this->planName());
        $this->refuses($this->admin, 'odsign_alterar_plano', $args, 'já está neste plano');
    }

    public function test_an_invented_coupon_or_a_card_number_do_nothing(): void
    {
        $args = ['plano_id' => (string) $this->plans['Team']->id];
        $this->assertFalse($this->ask($this->admin, 'odsign_alterar_plano', $args + ['forma_de_pagamento' => 'pix', 'cupom' => 'GRATIS100'])['ok']);
        $this->refuses($this->admin, 'odsign_alterar_plano', $args, 'pix, boleto ou cartao');
        $this->assertArrayHasKey('link_para_pagar', $this->does($this->admin, 'odsign_alterar_plano', $args + ['forma_de_pagamento' => 'cartao']));
        $this->assertSame(0, Subscription::where('account_id', $this->admin->account_id)->where('status', 'pending')->count());
    }

    public function test_a_smaller_plan_is_scheduled_without_charging_and_can_be_given_up(): void
    {
        $this->contract($this->admin, 'Business', 'pix');
        $this->nextDay(3);
        $received = $this->asaas->received();
        $done = $this->confirms($this->admin, 'odsign_alterar_plano', ['plano_id' => (string) $this->plans['Team']->id], fn () => $this->assertNull($this->admin->account->subscription()->first()->next_plan_id));
        $this->assertSame(['Team', 'Business'], [$done['plano_novo'], $done['plano_ate_la']]);
        $this->assertSame(['Business', $received], [$this->planName(), $this->asaas->received()]);
        $this->assertSame('Team', $this->does($this->admin, 'odsign_resumo_da_conta')['conta']['mudanca_marcada']['plano']);
        $this->confirms($this->admin, 'odsign_desistir_da_mudanca');
        $this->assertNull($this->admin->account->subscription()->first()->next_plan_id);
        $this->refuses($this->admin, 'odsign_desistir_da_mudanca', [], 'Não há uma mudança');
    }

    public function test_it_cancels_an_unpaid_order_and_switches_the_payment_method(): void
    {
        $this->order($this->admin, 'Team', 'boleto')->assertOk();
        $this->confirms($this->admin, 'odsign_cancelar_pedido');
        $this->assertNull($this->admin->account->fresh()->pendingSubscription);

        $sub = $this->contract($this->admin, 'Team', 'pix');
        $this->nextDay(2);
        $this->refuses($this->admin, 'odsign_trocar_forma_de_pagamento', ['forma_de_pagamento' => 'pix'], 'já é Pix');
        $this->confirms($this->admin, 'odsign_trocar_forma_de_pagamento', ['forma_de_pagamento' => 'boleto'], fn () => $this->assertSame('PIX', $sub->fresh()->billing_type));
        $this->assertSame('BOLETO', $sub->fresh()->billing_type);
        $this->assertArrayHasKey('link', $this->does($this->admin, 'odsign_trocar_forma_de_pagamento', ['forma_de_pagamento' => 'cartao']));
    }

    public function test_cancelling_tells_the_right_to_the_money_back_only_in_the_first_seven_days(): void
    {
        $this->contract($this->admin, 'Team', 'pix');
        $this->assertStringContainsString('art. 49', $this->does($this->admin, 'odsign_cancelar_plano')['previa']['direito_de_arrependimento']);
        $this->nextDay(10);
        $this->assertArrayNotHasKey('direito_de_arrependimento', $this->does($this->admin, 'odsign_cancelar_plano')['previa']);
        $this->confirms($this->admin, 'odsign_cancelar_plano');
        $this->assertTrue($this->admin->account->subscription()->first()->canceledButActive());
        $this->assertSame('Team', $this->planName(), 'vale até o fim do período pago');
    }

    public function test_users_are_managed_by_the_administrator_and_never_the_own_access(): void
    {
        $this->contract($this->admin, 'Business', 'pix');
        $this->confirms($this->admin, 'odsign_gerenciar_usuario', ['acao' => 'convidar', 'nome' => 'Bia', 'email' => 'BIA@teste.test', 'perfil' => 'viewer'], fn () => $this->assertFalse(User::where('email', 'bia@teste.test')->exists()));
        $bia = User::where('email', 'bia@teste.test')->sole();
        $this->assertSame([$this->admin->account_id, 'viewer'], [$bia->account_id, $bia->role]);
        $id = ['usuario_id' => (string) $bia->id];
        $this->confirms($this->admin, 'odsign_gerenciar_usuario', $id + ['acao' => 'mudar_perfil', 'perfil' => 'sender']);
        $this->confirms($this->admin, 'odsign_gerenciar_usuario', $id + ['acao' => 'bloquear']);
        $this->assertSame(['sender', 'blocked'], [$bia->fresh()->role, $bia->fresh()->status]);
        $this->confirms($this->admin, 'odsign_gerenciar_usuario', $id + ['acao' => 'desbloquear']);
        foreach (['odsign_usuarios', 'odsign_gerenciar_usuario', 'odsign_webhooks', 'odsign_alterar_plano', 'odsign_atualizar_dados_da_conta'] as $tool) {
            $this->refuses($bia->fresh(), $tool, $id + ['acao' => 'excluir'], 'administrador');
        }
        $this->refuses($this->admin, 'odsign_gerenciar_usuario', ['usuario_id' => (string) $this->admin->id, 'acao' => 'bloquear'], 'próprio acesso');
        $other = User::factory()->create();
        $this->refuses($this->admin, 'odsign_gerenciar_usuario', ['usuario_id' => (string) $other->id, 'acao' => 'excluir'], 'não encontrado');
        $this->confirms($this->admin, 'odsign_gerenciar_usuario', $id + ['acao' => 'excluir'], fn () => $this->assertNotNull($bia->fresh()));
        $this->assertNull($bia->fresh());
    }

    public function test_company_data_changes_after_the_preview_and_keeps_the_settings(): void
    {
        $this->admin->account->update(['settings' => ['reminders' => ['delay' => 7]]]);
        $this->refuses($this->admin, 'odsign_atualizar_dados_da_conta', ['documento' => '111.111.111-11'], 'não é válido');
        $this->confirms($this->admin, 'odsign_atualizar_dados_da_conta', ['nome' => 'Padaria Sol', 'documento' => '11222333000181'], fn () => $this->assertNotSame('Padaria Sol', $this->admin->account->fresh()->name));
        $account = $this->admin->account->fresh();
        $this->assertSame(['Padaria Sol', '11.222.333/0001-81', 7], [$account->name, $account->document, $account->setting('reminders.delay')]);
    }

    public function test_webhooks_show_the_errors_without_the_secrets_of_the_address(): void
    {
        $this->contract($this->admin, 'Business', 'pix');
        $hook = Webhook::create(['account_id' => $this->admin->account_id, 'url' => 'https://cliente.test/gancho?chave=segredo', 'events' => ['envelope.sent'], 'secret' => 'assinatura-secreta', 'active' => true]);
        $hook->deliveries()->create(['event' => 'envelope.sent', 'payload' => [], 'attempts' => 3, 'status_code' => 500, 'error' => 'HTTP 500']);
        $answer = $this->ask($this->admin, 'odsign_webhooks');
        if (! $answer['ok']) {
            $this->assertStringContainsString('não estão no plano', $answer['erro']);

            return;
        }
        $text = json_encode($answer, JSON_UNESCAPED_UNICODE) ?: '';
        $this->assertStringContainsString('não entregue depois de 3', $text);
        $this->assertStringNotContainsString('segredo', $text);
        $this->assertStringNotContainsString('assinatura-secreta', $text);
        $this->does($this->admin, 'odsign_webhooks', ['webhook_id' => (string) $hook->id, 'acao' => 'desligar']);
        $this->assertFalse($hook->fresh()->active);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationCatalog;
use Tests\Concerns\BillsWithAsaas;
use Tests\TestCase;

/** Estorno e contestação do cartão: a equipe é avisada, e o estorno total da mensalidade em curso encerra o plano. */
class RefundAndDisputeTest extends TestCase
{
    use BillsWithAsaas;

    protected User $team;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->team = User::factory()->superadmin()->create();
        $this->admin = $this->customer();
    }

    protected function reverse(string $id, string $status, string $event): void
    {
        $this->asaas->payments[$id]['status'] = $status;
        $this->asaas->event($event, $id);
        $this->deliver();
    }

    /** O que a equipe lê. @return list<array{0: string, 1: string}> */
    protected function notices(): array
    {
        return UserNotification::where('user_id', $this->team->id)->where('type', 'platform.payment_reversed')->orderBy('id')->get()
            ->map(fn (UserNotification $n) => [($p = NotificationCatalog::present($n))['title'], $p['body']])->all();
    }

    public function test_a_full_refund_ends_the_plan_here_and_in_the_asaas(): void
    {
        $this->admin->account->forceFill(['free_until' => '2026-12-21'])->save();
        $sub = $this->contract($this->admin, 'Team', 'credit_card');
        $this->nextDay(3);
        $id = $this->firstCharge($sub->id);
        $this->reverse($id, 'REFUNDED', 'PAYMENT_REFUNDED');
        $this->reverse($id, 'REFUNDED', 'PAYMENT_REFUNDED'); // entregue de novo

        $account = $this->admin->account->fresh();
        $this->assertSame(['canceled', true, 0], [$sub->fresh()->status, $account->sendingPaused(), $account->limit('max_envelopes_month')]);
        $this->assertSame('O pagamento do plano Team foi estornado. Para voltar a enviar envelopes, um administrador da conta precisa contratar um plano em Configurações › Plano e cobrança.', $account->pausedMessage());
        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()], 'nada mais é cobrado');
        $this->assertSame(0, Payment::whereIn('status', ['pending', 'overdue'])->count());
        $this->assertSame([['O pagamento de R$ 29,90 de '.$account->name.' foi estornado', 'O plano Team terminou, e a cobrança recorrente foi cancelada. Para manter o plano mesmo assim, dê uma cortesia em Cobranças.']], $this->notices());
        $ended = NotificationCatalog::present(UserNotification::where('user_id', $this->admin->id)->where('type', 'billing.plan_ended')->sole());
        $this->assertSame('O pagamento foi estornado, e o envio de envelopes está parado até contratar um plano em Plano e cobrança.', $ended['body']);

        // Os documentos seguem abertos, e contratar de novo volta tudo.
        $this->actingAs($this->admin->fresh())->get(route('envelopes.index'))->assertOk();
        $this->contract($this->admin, 'Business');
        $this->assertFalse($this->admin->account->fresh()->sendingPaused());
    }

    public function test_with_free_days_left_the_account_goes_back_to_the_free_plan(): void
    {
        $sub = $this->contract($this->admin, 'Team');
        $this->reverse($this->firstCharge($sub->id), 'REFUNDED', 'PAYMENT_REFUNDED');

        $account = $this->admin->account->fresh();
        $this->assertSame(['Starter', 'active', 'canceled'], [$account->plan->name, $account->status, $sub->fresh()->status]);
    }

    public function test_a_dispute_a_partial_refund_and_an_old_fee_only_warn_the_team(): void
    {
        $sub = $this->contract($this->admin, 'Team', 'credit_card');
        $first = $this->firstCharge($sub->id);
        $this->reverse($first, 'CHARGEBACK_REQUESTED', 'PAYMENT_CHARGEBACK_REQUESTED');
        $this->reverse($first, 'CHARGEBACK_DISPUTE', 'PAYMENT_CHARGEBACK_DISPUTE');
        $this->reverse($first, 'RECEIVED', 'PAYMENT_PARTIALLY_REFUNDED');
        $name = $this->admin->account->name;
        $this->assertSame([
            [$name.' contestou no cartão o pagamento de R$ 29,90', 'O plano continua valendo. Responda à contestação no Asaas, dentro do prazo, ou acerte com o cliente.'],
            ['Parte do pagamento de R$ 29,90 de '.$name.' foi estornada', 'O plano continua valendo.'],
        ], $this->notices());
        $this->assertSame('received', Payment::where('asaas_payment_id', $first)->value('status'));

        // Com o mês seguinte pago, devolver o primeiro não tira o plano de quem está em dia.
        $this->nextDay(31);
        $second = Payment::where('subscription_id', $sub->id)->whereKeyNot(Payment::where('asaas_payment_id', $first)->value('id'))->orderBy('due_date')->first();
        $this->asaas->pay($second->asaas_payment_id);
        $this->deliver();
        $this->reverse($first, 'REFUNDED', 'PAYMENT_REFUNDED');
        $this->assertSame(['active', 'Team', 'refunded'], [$sub->fresh()->status, $this->admin->account->fresh()->plan->name, Payment::where('asaas_payment_id', $first)->value('status')]);
        $this->assertSame('O estorno não mudou o plano da conta.', $this->notices()[2][1]);
        $this->assertSame(1, Subscription::where('account_id', $this->admin->account_id)->where('status', 'active')->count());
    }
}

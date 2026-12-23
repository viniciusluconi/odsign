<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\BillingService;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BillsWithAsaas;
use Tests\TestCase;

/** A suspensão feita pela equipe só a equipe desfaz; a automática, o pagamento. */
class AccountSuspensionTest extends TestCase
{
    use BillsWithAsaas;

    protected User $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->team = User::factory()->superadmin()->create();
    }

    /** O menu da conta e o lote suspendem e reativam. A edição grava só os dados: a situação que vier nela não vale. */
    protected function set(Account $account, string $status, string $how): TestResponse
    {
        $this->actingAs($this->team);
        $response = match ($how) {
            'menu' => $this->post(route('superadmin.accounts.status', $account), ['status' => $status]),
            'lote' => $this->post(route('superadmin.accounts.bulk'), ['action' => $status === 'active' ? 'activate' : 'suspend', 'ids' => [$account->id]]),
            'edição' => $this->put(route('superadmin.accounts.update', $account), ['name' => $account->name, 'plan_id' => $account->plan_id, 'document' => $account->document, 'status' => $status]),
        };
        $this->assertSame($status, $account->fresh()->status, $how);

        return $response;
    }

    public function test_a_payment_does_not_lift_a_suspension_made_by_the_team(): void
    {
        foreach (['menu', 'lote'] as $how) {
            // Os dias grátis acabaram, e a equipe reativou a conta à mão.
            $admin = $this->customer();
            $account = $admin->account;
            $account->forceFill(['free_until' => '2026-12-21'])->save();
            $this->schedule(['billing:free-plans']);
            $this->assertTrue($account->fresh()->awaitingPlan());
            $this->set($account->fresh(), 'active', $how);
            $order = $this->order($admin, 'Team')->assertOk()->json('order');
            $this->deliver();

            // Depois, a equipe suspende: o administrador não entra, e o pagamento do pedido não reativa.
            $this->set($account->fresh(), 'suspended', $how);
            $account->refresh();
            $this->assertSame([false, false, true], [$account->awaitingPlan(), $admin->fresh()->canSignIn(), $account->suspended_at !== null], $how);
            $this->asaas->pay(substr($order['pix']['payload'], 4));
            $this->deliver();
            $this->assertSame(['suspended', 'Team'], [$account->fresh()->status, $account->fresh()->plan->name], $how);

            $this->set($account->fresh(), 'active', $how);
            $this->assertTrue($admin->fresh()->canSignIn());
        }
    }

    public function test_suspending_again_keeps_the_automatic_return_and_the_team_can_still_take_over(): void
    {
        foreach ([[['suspended'], 'active'], [['active', 'suspended'], 'suspended']] as [$steps, $afterPaying]) {
            $admin = $this->customer();
            $this->contract($admin, 'Team');
            $this->nextDay(39);
            $account = $admin->account;
            $this->assertSame('suspended', $account->fresh()->status, 'a mensalidade de janeiro venceu há mais de 7 dias');

            // No lote com outras contas, a que já estava suspensa por atraso não muda; reativada e suspensa à mão, é da equipe.
            foreach ($steps as $status) {
                $this->set($account->fresh(), $status, 'lote');
            }
            $this->asaas->pay(Payment::where('account_id', $account->id)->where('status', 'overdue')->value('asaas_payment_id'));
            $this->deliver();
            $this->assertSame($afterPaying, $account->fresh()->status);
        }
    }

    public function test_editing_the_account_keeps_the_reason_of_the_suspension(): void
    {
        $admin = $this->customer();
        $admin->account->forceFill(['free_until' => '2026-12-21'])->save();
        $this->schedule(['billing:free-plans']);
        $this->set($admin->account->fresh(), 'suspended', 'edição');

        $this->assertTrue($admin->account->fresh()->awaitingPlan(), 'só os dados mudaram');
        $this->contract($admin, 'Team');
        $this->assertSame('active', $admin->account->fresh()->status);
    }

    public function test_what_is_paid_while_the_routine_runs_is_not_suspended(): void
    {
        $admin = $this->customer();
        $this->contract($admin, 'Team');
        $this->nextDay(38);
        $this->assertSame('active', $admin->account->fresh()->status);
        $late = Payment::where('account_id', $admin->account_id)->where('status', 'overdue')->sole();
        $this->asaas->pay($late->asaas_payment_id);
        $event = array_pop($this->asaas->events);

        // O pagamento chega depois de a rotina listar quem está em atraso e antes de ela suspender.
        $paid = false;
        Account::retrieved(function () use (&$paid, $event) {
            if (! $paid) {
                $paid = true;
                $this->hook(...array_values($event));
            }
        });
        $this->travel(1)->days();
        $this->schedule(['billing:suspend-overdue']);
        $this->assertSame([true, 'active', 'received'], [$paid, $admin->account->fresh()->status, $late->fresh()->status]);
    }

    public function test_what_changes_while_the_asaas_answers_is_kept(): void
    {
        [$pays, $byTeam] = [$this->customer(), $this->customer()];
        $this->contract($pays, 'Team');
        $this->contract($byTeam, 'Team');
        $this->nextDay(38);
        // O Asaas diz que a cobrança segue em aberto e, antes de a rotina suspender, uma conta paga e a equipe suspende a outra.
        $this->asaas->during['GET /payments/{id}'] = function () use ($pays, $byTeam) {
            $this->asaas->pay(Payment::where('account_id', $pays->account_id)->where('status', 'overdue')->value('asaas_payment_id'));
            $this->hook(...array_values(array_pop($this->asaas->events)))->assertOk();
            $this->asaas->during['GET /payments/{id}'] = fn () => $byTeam->account->fresh()->setStatusByTeam(false);
        };
        $this->travel(1)->days();
        $this->schedule(['billing:suspend-overdue']);

        $this->assertSame([], $this->asaas->during, 'as duas foram conferidas');
        $this->assertSame(['active', 'suspended'], [$pays->account->fresh()->status, $byTeam->account->fresh()->status]);
        $this->assertNull($byTeam->account->fresh()->setting(BillingService::SUSPENSION_MARK), 'a suspensão é da equipe, e só ela desfaz');
    }
}

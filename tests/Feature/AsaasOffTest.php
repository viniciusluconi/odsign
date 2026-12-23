<?php

namespace Tests\Feature;

use App\Jobs\CancelAsaasPayment;
use App\Jobs\CancelAsaasSubscription;
use App\Models\Feature;
use App\Models\Payment;
use App\Models\ReferralReward;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\Referrals;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCatalog;
use App\Services\SystemInfo;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/**
 * Integração Asaas desligada: o que é cancelado aqui continua cobrando lá. O cancelamento espera ela voltar, quanto tempo for,
 * e quem cancelou e a equipe leem isso.
 */
class AsaasOffTest extends TestCase
{
    use BillsWithAsaas;

    protected User $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->team = User::factory()->superadmin()->create();
    }

    /** Liga ou desliga a integração, como o painel faz: sem ela não há chave nem token do webhook. */
    protected function integration(bool $on): void
    {
        config(['services.asaas.key' => $on ? '$aact_TESTE' : null, 'services.asaas.webhook_token' => $on ? 'tok-123' : null]);
    }

    /** Os dias passam com a integração desligada: o Asaas segue cobrando, e nada dele chega aqui. */
    protected function daysOff(int $days): void
    {
        for ($i = 0; $i < $days; $i++) {
            $this->travel(1)->days();
            $this->asaas->day();
            $this->asaas->events = [];
            $this->schedule(['billing:suspend-overdue', 'billing:pending-orders', 'billing:canceled-plans']);
            $this->work();
        }
    }

    /** A integração volta, e a fila anda dentro de uma hora. */
    protected function backOn(): void
    {
        $this->integration(true);
        $this->travel(61)->minutes();
        $this->deliver();
    }

    /** @return list<string> */
    protected function warnings(): array
    {
        return UserNotification::where('user_id', $this->team->id)->where('type', 'platform.asaas')->orderBy('id')->get()
            ->map(fn (UserNotification $n) => ($p = NotificationCatalog::present($n))['title'].' '.$p['body'])->all();
    }

    protected const WAITING = 'Cancelamentos esperando o Asaas A integração está desligada, e o que foi cancelado aqui continua cobrando lá. Ligue em Integrações › Asaas: os cancelamentos saem sozinhos em até uma hora.';

    public function test_an_order_canceled_with_the_integration_off_leaves_the_asaas_when_it_returns(): void
    {
        $admin = $this->customer();
        $this->order($admin, 'Team')->assertOk();
        $this->deliver();
        $this->integration(false);
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel'))->assertSessionHas('success', 'Pedido cancelado. Seu plano atual continua o mesmo. O sistema de pagamentos não respondeu agora, e a cobrança sai de lá assim que ele voltar: se ela ainda chegar, não precisa pagar.');
        $this->work();
        $this->assertCount(1, $this->asaas->charging(), 'ainda cobrando lá');
        $this->assertSame([self::WAITING], $this->warnings());

        // Mais do que as tentativas de quando o Asaas não responde: nada se perde, e a equipe não lê o mesmo todo dia.
        $this->daysOff(5);
        $this->assertCount(1, $this->asaas->charging());
        $this->assertSame([0, 1], [DB::table('failed_jobs')->count(), DB::table('jobs')->count()]);
        $this->assertCount(1, $this->warnings());
        $this->assertTrue(app(SystemInfo::class)->queue()['ok'], 'esperar não é fila parada');

        $this->backOn();
        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()]);
        $this->assertSame([0, 0], [DB::table('failed_jobs')->count(), DB::table('jobs')->count()]);
        $this->nextDay(41);
        $this->assertSame(['active', []], [$admin->account->fresh()->status, $this->bell($admin)], 'conta gratuita, sem dever nada');
    }

    public function test_the_wait_does_not_use_the_attempts_for_when_the_asaas_does_not_answer(): void
    {
        $admin = $this->customer();
        $this->order($admin, 'Team')->assertOk();
        $this->deliver();
        $this->integration(false);
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel'));
        $this->work();
        foreach (range(1, 9) as $i) {
            $this->travel(61)->minutes();
            $this->work();
        }

        // Ligada de novo, com o Asaas fora do ar por mais um dia.
        $this->integration(true);
        $this->asaas->fail['DELETE /subscriptions/{id}'] = [FakeAsaas::DOWN, 500, 503, FakeAsaas::DOWN, null];
        $this->nextDay(2);
        $this->assertSame([[], 0], [$this->asaas->charging(), DB::table('failed_jobs')->count()]);
    }

    public function test_the_subscription_replaced_by_the_team_stops_charging_when_it_returns(): void
    {
        $admin = $this->customer();
        $old = $this->contract($admin, 'Team');
        $this->integration(false);
        $define = fn (User $of) => $this->actingAs($this->team)->post(route('superadmin.billing.subscribe'), ['account_id' => $of->account_id, 'plan_id' => $this->plans['Business']->id, 'discount' => 0, 'courtesy' => true, 'billing_type' => 'BOLETO', 'next_due_date' => '2026-12-30']);
        $define($admin)->assertSessionHas('success', 'Assinatura salva. A integração Asaas está desligada: a assinatura anterior continua cobrando lá até você ligar.');
        // Quem nunca esteve no Asaas não tem o que esperar.
        $define($this->customer())->assertSessionHas('success', 'Assinatura salva.');
        $this->work();
        $this->assertSame([$old->asaas_subscription_id], $this->asaas->charging());

        $this->backOn();
        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()]);
        $this->assertSame('Business', $admin->account->fresh()->plan->name);
    }

    public function test_a_charge_canceled_by_the_team_leaves_the_asaas_when_it_returns(): void
    {
        $admin = $this->customer('Team');
        $create = fn (string $description) => $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 80, 'due_date' => '2026-12-30', 'description' => $description, 'billing_type' => 'BOLETO']);
        $charge = fn (string $description) => Payment::where('description', $description)->sole();
        $create('Consultoria')->assertSessionHas('success');
        $create('Treinamento')->assertSessionHas('success');
        // Esta ficou sem resposta na criação, e não se sabe se ela existe lá.
        $this->asaas->fail = ['POST /payments' => [FakeAsaas::LOST], 'GET /payments' => [FakeAsaas::DOWN]];
        $create('Suporte')->assertSessionHas('error');
        $this->asaas->events = [];
        $this->integration(false);
        $create('Só daqui')->assertSessionHas('success');

        $off = ' A integração Asaas está desligada: ';
        $this->post(route('superadmin.billing.cancel', $charge('Consultoria')))->assertSessionHas('success', 'Cobrança cancelada.'.$off.'o link de pagamento segue valendo lá até você ligar.');
        $this->post(route('superadmin.billing.cancel', $charge('Suporte')))->assertSessionHas('success', 'Cobrança cancelada.'.$off.'o link de pagamento segue valendo lá até você ligar.');
        $this->post(route('superadmin.billing.paid', $charge('Treinamento')))->assertSessionHas('success', 'Cobrança marcada como paga.'.$off.'lá ela segue em aberto. Dê baixa nela também no painel do Asaas.');
        $this->post(route('superadmin.billing.cancel', $charge('Só daqui')))->assertSessionHas('success', 'Cobrança cancelada.');
        $this->work();
        $this->assertCount(3, $this->asaas->open());

        $this->backOn();
        $this->assertSame([$charge('Treinamento')->asaas_payment_id], $this->asaas->open(), 'as canceladas saíram');
        $this->assertSame(['canceled', 'received', 'canceled'], [$charge('Consultoria')->status, $charge('Treinamento')->status, $charge('Suporte')->status]);
        $this->assertCount(1, $this->warnings());
    }

    public function test_nothing_of_a_deleted_account_is_left_charging(): void
    {
        $admin = $this->customer();
        $this->contract($admin, 'Team');
        $this->actingAs($this->team)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 500, 'due_date' => '2026-12-30', 'description' => 'Treinamento', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        $this->integration(false);
        $this->delete(route('superadmin.accounts.destroy', $admin->account_id))->assertSessionHas('success');
        $this->work();
        $this->assertSame([self::WAITING], $this->warnings(), 'a equipe sabe que a conta ainda é cobrada');
        $this->daysOff(3);
        $this->assertCount(1, $this->asaas->charging());

        $this->backOn();
        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()]);
    }

    public function test_the_end_of_a_canceled_plan_waits_too(): void
    {
        $admin = $this->customer();
        $this->contract($admin, 'Team', 'credit_card');
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->deliver();
        $this->nextDay(30);
        $this->integration(false);
        $this->daysOff(3);
        $this->assertSame('canceled', Subscription::sole()->status);
        $this->assertFalse(array_first($this->asaas->subscriptions)['deleted']);

        $this->backOn();
        $this->assertTrue(array_first($this->asaas->subscriptions)['deleted'], 'a inativa também sai de lá');
    }

    public function test_the_plan_is_only_said_to_be_canceled_when_the_asaas_can_be_asked(): void
    {
        $admin = $this->customer();
        $sub = $this->contract($admin, 'Team', 'credit_card');
        $cancel = fn () => $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'));
        // Com o número da assinatura no Asaas e sem ele (a resposta da criação se perdeu).
        foreach ([$sub->asaas_subscription_id, null] as $id) {
            $sub->update(['asaas_subscription_id' => $id]);
            $this->integration(false);
            $cancel()->assertSessionHas('error', 'Não foi possível concluir agora: a integração de pagamentos está indisponível. Fale com o suporte.');
            $this->assertNull($sub->fresh()->canceled_at);
        }

        $this->integration(true);
        $cancel()->assertSessionHas('success');
        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()]);
    }

    public function test_the_free_month_is_not_spent_while_the_charge_would_still_be_made(): void
    {
        Feature::where('key', 'referral')->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $referrer = $this->customer(account: ['name' => 'acme', 'email' => 'financeiro@acme.test'], user: ['email' => 'dono@acme.test']);
        $referred = $this->customer(account: ['name' => 'beta', 'email' => 'financeiro@beta.test', 'document' => '11.222.333/0001-81'], user: ['email' => 'dono@beta.test']);
        app(Referrals::class)->attach($referred->account, ['referral' => app(Referrals::class)->codeFor($referrer->account)]);
        $this->contract($referrer, 'Team');
        $this->nextDay();
        $this->order($referred, 'Team')->assertOk();
        // A equipe dá baixa no primeiro pagamento do indicado com a integração desligada.
        $this->deliver();
        $this->integration(false);
        $this->actingAs($this->team)->post(route('superadmin.billing.paid', Payment::where('account_id', $referred->account_id)->oldest('id')->firstOrFail()))->assertSessionHas('success');
        $this->work();
        $next = Payment::where('account_id', $referrer->account_id)->where('status', 'pending')->sole();
        $reward = ReferralReward::where('account_id', $referrer->account_id)->sole();
        $this->assertSame(['pending', 'PENDING'], [$reward->status, $this->asaas->payments[$next->asaas_payment_id]['status']]);

        // Ligada, a mensalidade seguinte que o Asaas gera, 40 dias antes de vencer, aplica o mês na de janeiro.
        $this->integration(true);
        $this->nextDay(22);
        $this->assertSame(['applied', 'canceled', true], [$reward->fresh()->status, $next->fresh()->status, $this->asaas->payments[$next->asaas_payment_id]['deleted']]);
    }

    /** O que a versão anterior deixou na fila, ou na lista de falhas, só leva o número da assinatura: também sai do Asaas. */
    public function test_a_removal_queued_by_the_previous_version_still_leaves_the_asaas(): void
    {
        $subs = collect(['Team', 'Business'])->map(fn (string $plan) => $this->contract($this->customer(), $plan));
        foreach ($subs as $sub) {
            $sub->update(['status' => 'canceled']);
            CancelAsaasSubscription::dispatch($sub->asaas_subscription_id);
        }
        $this->assertCount(2, $this->asaas->charging());
        foreach (DB::table('jobs')->get() as $row) {
            $payload = json_decode($row->payload, true);
            $job = unserialize($payload['data']['command']);
            unset($job->customer);
            $payload['data']['command'] = serialize($job);
            DB::table('jobs')->where('id', $row->id)->update(['payload' => json_encode($payload)]);
        }
        // Uma é tentada com a integração desligada, e espera; depois, as duas saem.
        $this->integration(false);
        $this->work();
        $this->assertSame([0, 2], [DB::table('failed_jobs')->count(), DB::table('jobs')->count()]);
        $this->backOn();
        $this->assertSame([[], 0], [$this->asaas->charging(), DB::table('failed_jobs')->count()]);
    }

    public function test_without_a_queue_the_removal_fails_instead_of_looping(): void
    {
        $this->integration(false);
        foreach ([CancelAsaasSubscription::class => 'sub_1', CancelAsaasPayment::class => 'pay_1'] as $job => $id) {
            try {
                $job::dispatchSync($id);
                $this->fail('A integração está desligada: a remoção não foi feita.');
            } catch (\RuntimeException $e) {
                $this->assertSame('Integração Asaas não configurada.', $e->getMessage());
            }
        }
        $this->assertSame(0, DB::table('jobs')->count());
    }
}

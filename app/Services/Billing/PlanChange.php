<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Notifications\AccountAlerts;
use App\Support\Dates;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Mudar para um plano menor (decisão de 23/12/2026): nada é cobrado agora. O plano atual, já pago, segue até o próximo vencimento, e o
 * novo começa nesse dia, com a cobrança dele já no preço novo. É a mesma assinatura no Asaas, com a mesma forma de pagamento: só o
 * valor muda, também o da cobrança que já foi gerada. Até lá dá para desistir.
 *
 * O plano maior segue pela contratação (BillingService::checkout): começa ao pagar, e a página avisa que os dias já pagos do atual
 * não são descontados.
 */
class PlanChange
{
    protected const FAILED = 'Não foi possível mudar o plano agora. Nada foi alterado: tente de novo em alguns minutos.';

    public function __construct(protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= AsaasClient::fromConfig();
    }

    /** A assinatura paga em dia, com dias já pagos pela frente, ou null. */
    public function current(Account $account): ?Subscription
    {
        $sub = $account->subscription()->with('plan')->first();
        $until = $sub?->paidUntil();

        return $sub && $sub->status === 'active' && ! $sub->courtesy && ! $sub->canceled_at && $sub->effectiveValue() > 0
            && (int) $sub->plan_id === (int) $account->plan_id && $until && $until > Dates::today() ? $sub : null;
    }

    /** Plano menor que o da assinatura, no mesmo ciclo: é o que começa no próximo vencimento. */
    public static function smaller(Subscription $current, Plan $plan): bool
    {
        return $current->plan && $plan->selfServiceAvailable() && $plan->cycle === $current->plan->cycle && (float) $plan->price < (float) $current->plan->price;
    }

    /** A assinatura em que dá para marcar a mudança para este plano, ou null (é contratação). */
    public function available(Account $account, Plan $plan): ?Subscription
    {
        $sub = $this->current($account);

        return $sub && self::smaller($sub, $plan) ? $sub : null;
    }

    /** @throws RuntimeException com a mensagem para a pessoa */
    public function schedule(Account $account, Plan $plan): Subscription
    {
        return $this->locked($account, function () use ($account, $plan) {
            // Um pedido de outro plano em aberto perde o sentido; o que acabou de ser pago já vale, e a pessoa confere antes.
            $billing = app(BillingService::class);
            if ($order = $account->pendingSubscription()->first()) {
                if (! $billing->confirmPending($order)) {
                    throw new RuntimeException(self::FAILED);
                }
                if (in_array($order->status, ['active', 'overdue'], true)) {
                    throw new RuntimeException('O pagamento do plano '.$order->plan?->name.' acabou de ser aprovado, e ele já está ativo no lugar do anterior. Confira antes de mudar.');
                }
                $order->status === 'pending' && $billing->cancelPending($order);
            }
            $sub = $this->available($account->refresh(), $plan) ?? throw new RuntimeException('Esta mudança não está mais disponível. Recarregue a página e confira o seu plano.');
            $on = (string) $sub->paidUntil();
            $this->charge($sub, $plan->effectivePrice(), 'Plano '.$plan->name);
            $sub->update(['next_plan_id' => $plan->id, 'next_plan_on' => $on, 'next_value' => $plan->price, 'next_discount' => $plan->discountAmount()]);
            ActivityLog::record('plan_change_scheduled', $account, ['from' => $sub->plan->name, 'plan' => $plan->name, 'on' => $on], 'Mudança do plano '.$sub->plan->name.' para o '.$plan->name.' marcada para '.Dates::date($on));

            return $sub->fresh(['plan', 'nextPlan']);
        });
    }

    /** Desiste da mudança marcada: tudo segue como estava. @throws RuntimeException com a mensagem para a pessoa */
    public function undo(Account $account): Subscription
    {
        return $this->locked($account, function () use ($account) {
            $sub = $account->subscription()->with(['plan', 'nextPlan'])->first();
            if (! $sub?->next_plan_id) {
                throw new RuntimeException('Não há uma mudança de plano marcada.');
            }
            $this->charge($sub, $sub->effectiveValue(), 'Plano '.$sub->plan?->name);
            $sub->update(self::cleared());
            ActivityLog::record('plan_change_undone', $account, ['plan' => $sub->plan?->name], 'Mudança de plano desfeita: a conta continua no '.$sub->plan?->name);

            return $sub;
        });
    }

    /** O que limpar da assinatura quando a mudança vale, é desfeita ou perde o sentido (o plano foi cancelado). @return array<string, null> */
    public static function cleared(): array
    {
        return ['next_plan_id' => null, 'next_plan_on' => null, 'next_value' => null, 'next_discount' => null];
    }

    /** Rotina da meia-noite de Brasília (billing:plan-changes): as mudanças cujo dia chegou passam a valer. */
    public function apply(): int
    {
        $count = 0;
        Subscription::whereNotNull('next_plan_id')->whereDate('next_plan_on', '<=', Dates::today())->whereIn('status', ['active', 'overdue'])->whereNull('canceled_at')->orderBy('id')->get()
            ->each(function (Subscription $due) use (&$count) {
                $count += rescue(fn () => DB::transaction(fn () => $this->start($due)), false) ? 1 : 0;
            });

        return $count;
    }

    protected function start(Subscription $due): bool
    {
        Account::lockForBilling($due->account_id);
        $sub = Subscription::with(['account', 'plan', 'nextPlan'])->whereKey($due->id)->whereNull('canceled_at')->whereIn('status', ['active', 'overdue'])->first();
        if (! $sub?->nextPlan || ! $sub->account) {
            return false;
        }
        [$from, $plan, $account] = [$sub->plan, $sub->nextPlan, $sub->account];
        // O cupom valia para o plano de antes.
        $sub->update(['plan_id' => $plan->id, 'value' => $sub->next_value, 'discount' => $sub->next_discount, 'coupon_id' => null, 'coupon_discount' => 0] + self::cleared());
        if ((int) $account->plan_id === (int) $from?->id) {
            $account->update(['plan_id' => $plan->id]);
        }
        ActivityLog::record('plan_change_applied', $account, ['from' => $from?->name, 'plan' => $plan->name], 'O plano '.$plan->name.' começou, no lugar do '.$from?->name.', como a conta marcou', true);
        rescue(fn () => DB::transaction(fn () => app(AccountAlerts::class)->planActivated($account, $plan, $sub->id.':'.$plan->id, scheduled: true)));

        return true;
    }

    /**
     * Preço das próximas mensalidades, aqui e no Asaas, inclusive o da que já foi gerada (`updatePendingPayments`). Sem resposta,
     * confere lá antes de dizer que não deu.
     */
    protected function charge(Subscription $sub, float $value, string $description): void
    {
        if ($sub->asaas_subscription_id) {
            if (! $this->asaas->configured()) {
                throw new RuntimeException(self::FAILED);
            }
            try {
                $this->asaas->updateSubscription($sub->asaas_subscription_id, ['value' => $value, 'description' => $description, 'updatePendingPayments' => true]);
            } catch (AsaasRequestException $e) {
                $there = rescue(fn () => $this->asaas->getSubscription($sub->asaas_subscription_id), [], false);
                if (! is_numeric($there['value'] ?? null) || abs((float) $there['value'] - $value) >= 0.005) {
                    throw new RuntimeException(self::FAILED);
                }
            }
        }
        $sub->openFees()->where('status', 'pending')->update(['value' => $value, 'description' => $description]);
    }

    /** A mesma trava do cancelamento e do desfazer: uma mudança na assinatura por vez. */
    protected function locked(Account $account, \Closure $fn): Subscription
    {
        return Cache::lock('plan-cancel:'.$account->id, 60)->block(10, $fn);
    }
}

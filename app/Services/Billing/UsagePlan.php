<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\SavedCard;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Notifications\AccountAlerts;
use App\Services\WebhookDispatcher;
use App\Support\Dates;
use App\Support\EnvelopeQuota;
use App\Support\TaxId;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Entrar e sair do Pague pelo uso, e ligar o excedente (Configurações › Plano e cobrança, só administradores). Nada é cobrado ao ativar.
 *
 * - Do gratuito, do teste ou com os envios parados por falta de plano: vale na hora. Os já enviados no Starter no mês saem dos grátis.
 * - De um plano com mensalidade: a renovação para (PlanCancellation) e o uso começa no fim do período pago; até lá dá para desfazer.
 * - Para um plano com mensalidade: é a contratação de sempre, ao pagar (BillingService::activatePending).
 * - Cancelar: na hora. O que já foi enviado sai na fatura do dia 1º; a conta volta ao Starter, se ainda tiver dias grátis, ou para de
 *   enviar até contratar.
 */
class UsagePlan
{
    public function __construct(protected UsageBilling $billing) {}

    public static function plan(): ?Plan
    {
        return Plan::where('usage_based', true)->orderBy('id')->first();
    }

    /** O que impede a conta de ativar (null = pode). */
    public function blocker(Account $account): ?string
    {
        $sub = $account->subscription()->first();

        return match (true) {
            ! $this->billing->offered(UsageBilling::USAGE, $account) || ! self::plan() => 'O Pague pelo uso não está disponível para a sua conta.',
            $account->blocked() => 'A conta não está ativa.',
            UsageBilling::onUsage($account) && ! $account->awaitingPlan() => 'Sua conta já está no Pague pelo uso.',
            is_array($account->setting(UsageBilling::NEXT)) => 'O Pague pelo uso já está marcado para começar no fim do período pago.',
            $account->payments()->where('status', 'overdue')->owed()->exists() => 'Há uma cobrança vencida. Pague antes de mudar de plano.',
            $sub && ($sub->courtesy || $sub->status === 'courtesy') => 'Sua conta tem um plano de cortesia. Para mudar, fale com o suporte.',
            default => null,
        };
    }

    /**
     * Ativa com o cartão já guardado. Devolve o último dia do plano atual, quando ele ainda tem dias pagos; null: já vale.
     *
     * @throws RuntimeException com a mensagem para a pessoa
     */
    public function activate(Account $account, User $by): ?string
    {
        $billing = app(BillingService::class);
        if ($order = $account->pendingSubscription()->first()) {
            if (! $billing->confirmPending($order)) {
                throw new RuntimeException(BillingService::waiting($order));
            }
            if (in_array($order->status, ['active', 'overdue'], true)) {
                throw new RuntimeException('O pagamento do plano '.$order->plan?->name.' acabou de ser aprovado, e ele já está ativo. Confira antes de mudar.');
            }
        }
        $this->check($account->refresh());
        if ($order?->status === 'pending') {
            $billing->cancelPending($order);
        }
        $sub = $account->subscription()->first();
        if ($sub && in_array($sub->status, ['active', 'overdue'], true) && $sub->effectiveValue() > 0) {
            return $this->schedule($account, $sub, $by);
        }
        DB::transaction(function () use ($account, $by) {
            Account::lockForBilling($account->id);
            $account->refresh()->unsetRelations();
            $this->check($account);
            // Em teste grátis: ele termina aqui, sem voltar ao plano de antes.
            Subscription::where('account_id', $account->id)->where('status', 'trial')->update(['status' => 'canceled']);
            $from = $account->plan?->name;
            $this->start($account, self::plan());
            ActivityLog::record('usage_started', $account, ['from' => $from], 'Pague pelo uso ativado por '.$by->name);
        });

        return null;
    }

    /** @throws RuntimeException */
    protected function check(Account $account): void
    {
        if ($why = $this->blocker($account)) {
            throw new RuntimeException($why);
        }
        if (! TaxId::valid($account->document)) {
            throw new RuntimeException('Informe o CPF ou CNPJ da conta.');
        }
        if (! SavedCard::where('account_id', $account->id)->exists()) {
            throw new RuntimeException('Cadastre um cartão de crédito para ativar o Pague pelo uso.');
        }
    }

    /** A renovação para agora, e o uso começa no dia seguinte ao último já pago (PlanCancellation::end). */
    protected function schedule(Account $account, Subscription $sub, User $by): string
    {
        // Antes do cancelamento: os avisos dele já dizem para onde a conta vai.
        self::settings($account, fn (array $s) => [UsageBilling::NEXT => ['subscription_id' => $sub->id, 'by' => $by->id, 'at' => now()->toIso8601String()]] + $s);
        if (! $sub->canceled_at) {
            try {
                $sub = app(PlanCancellation::class)->cancel($account, $by);
            } catch (\Throwable $e) {
                self::forget($account);
                throw $e;
            }
        }
        $until = $sub->refresh()->ends_at->toDateString();
        ActivityLog::record('usage_scheduled', $account, ['from' => $sub->plan?->name, 'until' => $until], 'Pague pelo uso marcado para depois de '.Dates::date($until).', no fim do plano '.$sub->plan?->name);

        return $until;
    }

    /** A conta escolheu o Pague pelo uso para o fim desta assinatura? O plano dele, ou null (PlanCancellation::fallbackPlan). */
    public static function after(?Account $account, Subscription $sub): ?Plan
    {
        return (int) ($account?->setting(UsageBilling::NEXT)['subscription_id'] ?? 0) === (int) $sub->id ? self::plan() : null;
    }

    /** O cancelamento foi desfeito: o plano continua, e o uso não começa mais. */
    public static function forget(Account $account): void
    {
        if (is_array($account->fresh()?->setting(UsageBilling::NEXT))) {
            self::settings($account, fn (array $s) => Arr::except($s, [UsageBilling::NEXT]));
        }
    }

    /** Põe a conta no Pague pelo uso, com ela travada por quem chamou. */
    public function start(Account $account, Plan $plan): void
    {
        $month = UsageBilling::monthOf(now());
        $settings = $account->settings ?? [];
        $free = $settings[UsageBilling::MARK]['free_used'] ?? [];
        unset($free[$month]);
        // Os que já saíram no plano gratuito neste mês gastam os mesmos envelopes grátis.
        $used = $account->onFreePlan() ? EnvelopeQuota::sentThisMonth($account->id) - array_sum($this->billing->charged($account)) : 0;
        $settings[UsageBilling::MARK] = ['since' => now()->toIso8601String(), 'free_used' => $free + ($used > 0 ? [$month => $used] : [])];
        unset($settings[UsageBilling::NEXT]);
        $account->update(['plan_id' => $plan->id, 'settings' => $settings]);
        $account->unsetRelation('plan');
        $account->reactivateWithPlan();
    }

    /**
     * Cancela o Pague pelo uso. Devolve o plano gratuito para onde a conta foi; null: os envios param até contratar.
     *
     * @throws RuntimeException com a mensagem para a pessoa
     */
    public function leave(Account $account, User $by): ?Plan
    {
        $fallback = DB::transaction(function () use ($account, $by) {
            Account::lockForBilling($account->id);
            $account->refresh()->unsetRelations();
            if (! UsageBilling::onUsage($account) || $account->awaitingPlan()) {
                throw new RuntimeException('Sua conta não está no Pague pelo uso.');
            }
            $fallback = TrialService::freePlanFor($account, Dates::today(), (int) $account->plan_id);
            if ($fallback) {
                $account->update(['plan_id' => $fallback->id]);
            } elseif (! $account->operatorAccount()) {
                // Também a que já estava parada por atraso: ao pagar, os envios só voltam quando ela contratar.
                $account->suspendAwaitingPlan('usage');
            }
            ActivityLog::record('usage_canceled', $account, ['fallback' => $fallback?->name], 'Pague pelo uso cancelado por '.$by->name.': '.($fallback ? 'a conta foi para o plano '.$fallback->name : 'envios parados até contratar um plano'));

            return $fallback;
        });
        app(AccountAlerts::class)->usageCanceled($account->refresh(), $by, $fallback, $this->billing->balance($account)['total']);

        return $fallback;
    }

    /** O que impede a conta de ligar o excedente (null = pode). */
    public function overageBlocker(Account $account): ?string
    {
        $sub = $account->subscription()->first();

        return match (true) {
            ! $this->billing->offered(UsageBilling::OVERAGE, $account) => 'O excedente não está disponível para a sua conta.',
            $account->status !== 'active' => 'Os envios da conta estão parados. Resolva a pendência antes de ligar o excedente.',
            UsageBilling::onUsage($account) || $sub?->status !== 'active' || $sub->effectiveValue() <= 0 => 'O excedente é para quem tem um plano pago em dia.',
            $account->limit('max_envelopes_month') === null => 'O seu plano não tem limite de envelopes: não há excedente a cobrar.',
            default => null,
        };
    }

    /** @throws RuntimeException com a mensagem para a pessoa */
    public function overage(Account $account, bool $on, User $by): void
    {
        if ($on && ($why = $this->overageBlocker($account->refresh()))) {
            throw new RuntimeException($why);
        }
        if ($on && ! SavedCard::where('account_id', $account->id)->exists()) {
            throw new RuntimeException('Cadastre um cartão de crédito para ligar o excedente.');
        }
        self::settings($account, fn (array $s) => [UsageBilling::OVERAGE_MARK => ['on' => $on, 'by' => $by->id, 'at' => now()->toIso8601String()]] + $s);
        // O limite do mês passa a valer de outro jeito, e nenhuma coluna que o Account acompanha mudou.
        app(WebhookDispatcher::class)->accountChanged($account);
        ActivityLog::record($on ? 'overage_on' : 'overage_off', $account, [], 'Excedente por envelope '.($on ? 'ligado' : 'desligado').' por '.$by->name);
    }

    /** Muda as configurações da conta a partir do que está gravado, com ela travada. @param  \Closure(array): array  $change */
    protected static function settings(Account $account, \Closure $change): void
    {
        DB::transaction(function () use ($account, $change) {
            Account::lockForBilling($account->id);
            $account->refresh()->update(['settings' => $change($account->settings ?? [])]);
        });
    }
}

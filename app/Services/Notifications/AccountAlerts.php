<?php

namespace App\Services\Notifications;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Avisos da conta no sino, para os administradores: 80% e 100% dos envelopes do mês, cota de WhatsApp ou SMS esgotada,
 * plano ativado, pagamento confirmado e cobrança vencida. Cada um sai uma vez (por mês, por cobrança ou por pedido).
 */
class AccountAlerts
{
    public function __construct(protected NotificationCenter $center) {}

    /** Depois de cada envio: a mesma contagem do limite do plano (EnvelopeService::assertMonthlyLimit). */
    public function usage(?Account $account): void
    {
        NotificationCenter::safely(function () use ($account) {
            $limit = $account?->limit('max_envelopes_month');
            if (! $account || ! $limit || $limit <= 0) {
                return;
            }
            $month = now()->startOfMonth();
            $used = Envelope::withoutGlobalScopes()->where('account_id', $account->id)->where('is_template', false)
                ->whereNotNull('sent_at')->where('sent_at', '>=', $month)->count();
            $ym = $month->format('Y-m');
            $data = ['used' => $used, 'limit' => $limit, 'month' => $ym];
            if ($used >= $limit) {
                $this->center->send($this->admins($account), 'plan.limit_reached', $data, 'account', $account->id, "limit:100:{$ym}", once: true);
            } elseif ($used >= (int) ceil($limit * 0.8)) {
                $this->center->send($this->admins($account), 'plan.limit_warning', $data, 'account', $account->id, "limit:80:{$ym}", once: true);
            }
        });
    }

    /** Convites pelo celular deixaram de sair porque a cota do plano acabou (uma vez por mês e canal). */
    public function channelQuota(Account $account, string $channel): void
    {
        NotificationCenter::safely(function () use ($account, $channel) {
            $ym = now()->format('Y-m');
            $limit = $account->limit($channel === 'sms' ? 'max_sms_month' : 'max_whatsapp_month');
            $this->center->send($this->admins($account), 'plan.channel_quota', ['channel' => $channel, 'limit' => $limit, 'month' => $ym], 'account', $account->id, "quota:{$channel}:{$ym}", once: true);
        });
    }

    public function planActivated(Account $account, ?Plan $plan, int|string $subscriptionId): void
    {
        NotificationCenter::safely(function () use ($account, $plan, $subscriptionId) {
            $this->center->send($this->admins($account), 'billing.plan_activated', ['plan' => $plan?->name], 'subscription', $subscriptionId, "plan:{$subscriptionId}", once: true);
        });
    }

    public function paymentConfirmed(Payment $payment): void
    {
        NotificationCenter::safely(function () use ($payment) {
            if ($account = $payment->account) {
                $this->center->send($this->admins($account), 'billing.payment_confirmed', ['value' => (float) $payment->value, 'description' => $payment->description], 'payment', $payment->id, "paid:{$payment->id}", once: true);
            }
        });
    }

    /** Cobrança vencida que conta como inadimplência (a de um pedido não pago não suspende a conta: fica de fora). */
    public function paymentOverdue(Payment $payment): void
    {
        NotificationCenter::safely(function () use ($payment) {
            $sub = $payment->subscription_id ? $payment->subscription()->first() : null;
            if (! ($account = $payment->account) || in_array($sub?->status, ['pending', 'canceled'], true)) {
                return;
            }
            $this->center->send($this->admins($account), 'billing.payment_overdue', ['value' => (float) $payment->value, 'due_date' => $payment->due_date?->toDateString()], 'payment', $payment->id, "overdue:{$payment->id}", once: true);
        });
    }

    /** @return Collection<int, User> */
    protected function admins(Account $account): Collection
    {
        return User::where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')->get();
    }
}

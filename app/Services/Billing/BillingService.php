<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;

/**
 * Assinaturas e cobranças. Quando o Asaas está configurado, espelha as operações lá;
 * sem ele, funciona localmente (cobranças registradas manualmente).
 */
class BillingService
{
    public function __construct(protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= AsaasClient::fromConfig();
    }

    public function ensureCustomer(Account $account): ?string
    {
        if (! $this->asaas->configured()) {
            return null;
        }
        if ($account->asaas_customer_id) {
            return $account->asaas_customer_id;
        }
        $customer = $this->asaas->createCustomer(array_filter([
            'name' => $account->name,
            'cpfCnpj' => preg_replace('/\D/', '', (string) $account->document) ?: null,
            'email' => $account->email,
            'externalReference' => (string) $account->id,
        ]));
        $account->update(['asaas_customer_id' => $customer['id']]);

        return $customer['id'];
    }

    /** Cria ou troca a assinatura da conta para o plano informado. */
    public function subscribe(Account $account, Plan $plan, array $opts = []): Subscription
    {
        $courtesy = (bool) ($opts['courtesy'] ?? false);
        $discount = (float) ($opts['discount'] ?? 0);
        $billingType = $opts['billing_type'] ?? 'UNDEFINED';
        $nextDue = $opts['next_due_date'] ?? now()->addDays(7)->toDateString();
        $value = (float) $plan->price;

        $current = $account->subscription;
        if ($current && $current->asaas_subscription_id && $this->asaas->configured()) {
            try {
                $this->asaas->cancelSubscription($current->asaas_subscription_id);
            } catch (\Throwable) {
            }
        }
        $current?->update(['status' => 'canceled']);

        $sub = $account->subscription()->create([
            'plan_id' => $plan->id,
            'status' => $courtesy ? 'courtesy' : 'active',
            'value' => $value,
            'discount' => $discount,
            'courtesy' => $courtesy,
            'billing_type' => $billingType,
            'next_due_date' => $nextDue,
        ]);
        $account->update(['plan_id' => $plan->id]);

        if (! $courtesy && $value - $discount > 0 && $this->asaas->configured()) {
            $customer = $this->ensureCustomer($account);
            $remote = $this->asaas->createSubscription([
                'customer' => $customer,
                'billingType' => $billingType,
                'value' => round($value - $discount, 2),
                'nextDueDate' => $nextDue,
                'cycle' => $plan->cycle === 'yearly' ? 'YEARLY' : 'MONTHLY',
                'description' => "Plano {$plan->name}",
                'externalReference' => 'sub:'.$sub->id,
            ]);
            $sub->update(['asaas_subscription_id' => $remote['id']]);
        }

        return $sub;
    }

    public function oneOff(Account $account, float $value, string $dueDate, string $description, string $billingType = 'UNDEFINED'): Payment
    {
        $payment = $account->payments()->create([
            'subscription_id' => $account->subscription?->id,
            'value' => $value,
            'due_date' => $dueDate,
            'status' => 'pending',
            'billing_type' => $billingType,
            'description' => $description,
        ]);
        if ($this->asaas->configured()) {
            $remote = $this->asaas->createPayment([
                'customer' => $this->ensureCustomer($account),
                'billingType' => $billingType,
                'value' => $value,
                'dueDate' => $dueDate,
                'description' => $description,
                'externalReference' => 'pay:'.$payment->id,
            ]);
            $payment->update(['asaas_payment_id' => $remote['id'], 'invoice_url' => $remote['invoiceUrl'] ?? null]);
        }

        return $payment;
    }

    public function cancelPayment(Payment $payment): void
    {
        if ($payment->asaas_payment_id && $this->asaas->configured()) {
            $this->asaas->cancelPayment($payment->asaas_payment_id);
        }
        $payment->update(['status' => 'canceled']);
    }

    public function markPaid(Payment $payment): void
    {
        if ($payment->asaas_payment_id && $this->asaas->configured()) {
            $this->asaas->receiveInCash($payment->asaas_payment_id, (float) $payment->value);
        }
        $payment->update(['status' => 'received', 'paid_at' => now()]);
        $this->reactivateIfClear($payment->account);
    }

    /** Processa o webhook do Asaas (eventos PAYMENT_*). */
    public function handleWebhook(array $payload): void
    {
        $event = $payload['event'] ?? '';
        $data = $payload['payment'] ?? null;
        if (! $data || ! str_starts_with($event, 'PAYMENT_')) {
            return;
        }

        $payment = Payment::where('asaas_payment_id', $data['id'])->first();
        if (! $payment) {
            $sub = isset($data['subscription']) ? Subscription::where('asaas_subscription_id', $data['subscription'])->first() : null;
            $accountId = $sub?->account_id ?? Account::where('asaas_customer_id', $data['customer'] ?? '')->value('id');
            if (! $accountId) {
                return;
            }
            $payment = Payment::create([
                'account_id' => $accountId,
                'subscription_id' => $sub?->id,
                'value' => $data['value'],
                'due_date' => $data['dueDate'],
                'billing_type' => $data['billingType'] ?? 'UNDEFINED',
                'description' => $data['description'] ?? null,
                'invoice_url' => $data['invoiceUrl'] ?? null,
                'asaas_payment_id' => $data['id'],
            ]);
        }

        $status = match ($event) {
            'PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED' => 'received',
            'PAYMENT_OVERDUE' => 'overdue',
            'PAYMENT_DELETED' => 'canceled',
            'PAYMENT_REFUNDED' => 'refunded',
            default => $payment->status,
        };
        $payment->update([
            'status' => $status,
            'paid_at' => $status === 'received' ? ($data['paymentDate'] ?? now()) : $payment->paid_at,
            'invoice_url' => $data['invoiceUrl'] ?? $payment->invoice_url,
            'value' => $data['value'] ?? $payment->value,
        ]);

        if ($status === 'overdue') {
            $payment->subscription?->update(['status' => 'overdue']);
        }
        if ($status === 'received') {
            if ($payment->subscription && $payment->subscription->status === 'overdue') {
                $payment->subscription->update(['status' => 'active']);
            }
            $this->reactivateIfClear($payment->account);
        }
    }

    /** Suspende contas com cobrança vencida há mais de N dias (0 = desligado). */
    public function suspendOverdue(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }
        $count = 0;
        Payment::where('status', 'overdue')->whereDate('due_date', '<=', now()->subDays($days))->with('account')->get()
            ->pluck('account')->filter()->unique('id')
            ->each(function (Account $a) use (&$count) {
                if ($a->status === 'active') {
                    $a->update(['status' => 'suspended', 'suspended_at' => now()]);
                    ActivityLog::record('suspended_overdue', $a, [], 'Suspensa automaticamente por inadimplência');
                    $count++;
                }
            });

        return $count;
    }

    protected function reactivateIfClear(?Account $account): void
    {
        if ($account && $account->status === 'suspended' && ! $account->payments()->where('status', 'overdue')->exists()) {
            $account->update(['status' => 'active', 'suspended_at' => null]);
        }
    }
}

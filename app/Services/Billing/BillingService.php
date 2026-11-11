<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Assinaturas e cobranças. Quando o Asaas está configurado, espelha as operações lá;
 * sem ele, funciona localmente (cobranças registradas manualmente).
 */
class BillingService
{
    /** Evento do webhook → status local (eventos fora da lista usam o status da cobrança no Asaas). */
    public const EVENT_STATUS = [
        'PAYMENT_RECEIVED' => 'received',
        'PAYMENT_CONFIRMED' => 'received',
        'PAYMENT_OVERDUE' => 'overdue',
        'PAYMENT_DELETED' => 'canceled',
        'PAYMENT_REFUNDED' => 'refunded',
        'PAYMENT_RECEIVED_IN_CASH_UNDONE' => 'pending',
    ];

    /** Status da cobrança no Asaas → status local (os demais, como estorno em andamento ou chargeback, não mudam o local). */
    public const REMOTE_STATUS = [
        'PENDING' => 'pending',
        'AWAITING_RISK_ANALYSIS' => 'pending',
        'RECEIVED' => 'received',
        'CONFIRMED' => 'received',
        'RECEIVED_IN_CASH' => 'received',
        'DUNNING_RECEIVED' => 'received',
        'OVERDUE' => 'overdue',
        'DUNNING_REQUESTED' => 'overdue',
        'REFUNDED' => 'refunded',
        'DELETED' => 'canceled',
    ];

    /** Chave em accounts.settings que marca a suspensão automática (só ela é desfeita sozinha ao quitar). */
    public const SUSPENSION_MARK = 'billing_suspended_at';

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
        $id = $this->remoteId($customer);
        $account->update(['asaas_customer_id' => $id]);

        return $id;
    }

    /** Cria ou troca a assinatura da conta para o plano informado. Se o Asaas recusar, nada muda localmente. */
    public function subscribe(Account $account, Plan $plan, array $opts = []): Subscription
    {
        $courtesy = (bool) ($opts['courtesy'] ?? false);
        $discount = (float) ($opts['discount'] ?? 0);
        $billingType = $opts['billing_type'] ?? 'UNDEFINED';
        $nextDue = $opts['next_due_date'] ?? Carbon::parse(Dates::today())->addDays(7)->toDateString();
        $value = (float) $plan->price;
        $charge = ! $courtesy && $value - $discount > 0 && $this->asaas->configured();
        // Cliente antes de mexer no banco: se falhar, nada local foi alterado.
        $customer = $charge ? $this->ensureCustomer($account) : null;

        // Pedido da contratação online em aberto perde o sentido quando a equipe define a assinatura.
        if ($pending = $account->pendingSubscription) {
            $this->cancelPending($pending);
        }

        $current = $account->subscription;
        $previous = ['status' => $current?->status, 'plan_id' => $account->plan_id];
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

        if ($charge) {
            try {
                $remote = $this->asaas->createSubscription([
                    'customer' => $customer,
                    'billingType' => $billingType,
                    'value' => round($value - $discount, 2),
                    'nextDueDate' => $nextDue,
                    'cycle' => $plan->cycle === 'yearly' ? 'YEARLY' : 'MONTHLY',
                    'description' => "Plano {$plan->name}",
                    'externalReference' => 'sub:'.$sub->id,
                ]);
                $sub->update(['asaas_subscription_id' => $this->remoteId($remote)]);
            } catch (\Throwable $e) {
                // Desfaz a troca: a assinatura anterior continua valendo (inclusive no Asaas).
                $sub->delete();
                $current?->update(['status' => $previous['status']]);
                $account->update(['plan_id' => $previous['plan_id']]);
                throw $e;
            }
        }

        // A assinatura anterior só é cancelada no Asaas depois que a nova foi aceita.
        if ($current?->asaas_subscription_id && $this->asaas->configured()) {
            try {
                $this->asaas->cancelSubscription($current->asaas_subscription_id);
            } catch (\Throwable) {
                // já cancelada/removida lá: segue com a troca
            }
        }

        return $sub;
    }

    /**
     * Contratação online (Configurações › Plano e cobrança): cria a assinatura no Asaas como pedido "pendente", com a
     * 1ª cobrança vencendo hoje e a forma de pagamento escolhida pelo cliente na página do Asaas (Pix, boleto ou
     * cartão). O plano da conta só muda quando essa cobrança é paga (activatePending); até lá a assinatura atual
     * continua valendo. Sem Asaas configurado não há contratação online (não haveria como cobrar).
     *
     * @return array{0: Subscription, 1: string|null} o pedido e o link de pagamento da 1ª cobrança (null se o Asaas
     *                                                ainda não a gerou: chega pelo webhook)
     */
    public function checkout(Account $account, Plan $plan): array
    {
        if (! $this->asaas->configured()) {
            throw new RuntimeException('A contratação online está indisponível no momento. Fale com o suporte.');
        }
        if (! $plan->selfServiceAvailable()) {
            throw new RuntimeException('Este plano não está disponível para contratação online.');
        }
        $current = $account->subscription;
        if ((int) $account->plan_id === (int) $plan->id && $current && $current->status !== 'canceled') {
            throw new RuntimeException('Sua conta já está neste plano.');
        }
        if (! preg_replace('/\D/', '', (string) $account->document)) {
            throw new RuntimeException('Informe o CPF ou CNPJ da conta para gerar a cobrança.');
        }
        // Um pedido em aberto por vez: trocar de plano ou de ciclo antes de pagar substitui o anterior.
        if ($pending = $account->pendingSubscription) {
            $this->cancelPending($pending);
        }

        $customer = $this->ensureCustomer($account);
        $value = round((float) $plan->price, 2);
        $sub = Subscription::create([
            'account_id' => $account->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
            'value' => $value,
            'discount' => 0,
            'courtesy' => false,
            'billing_type' => 'UNDEFINED',
            'next_due_date' => Dates::today(),
        ]);
        try {
            $remote = $this->asaas->createSubscription([
                'customer' => $customer,
                'billingType' => 'UNDEFINED',
                'value' => $value,
                'nextDueDate' => Dates::today(),
                'cycle' => $plan->cycle === 'yearly' ? 'YEARLY' : 'MONTHLY',
                'description' => "Plano {$plan->name}",
                'externalReference' => 'sub:'.$sub->id,
            ]);
            $sub->update(['asaas_subscription_id' => $this->remoteId($remote)]);
        } catch (\Throwable $e) {
            $sub->delete();
            throw $e;
        }
        ActivityLog::record('checkout_started', $account, ['plan' => $plan->name, 'value' => $value], 'Contratação online iniciada: '.$plan->name);

        return [$sub, $this->firstInvoiceUrl($sub)];
    }

    /**
     * Link de pagamento da cobrança em aberto do pedido. Busca no Asaas e espelha a cobrança aqui (o webhook pode
     * ainda não ter chegado). Falha de rede não impede a contratação: devolve null.
     */
    public function firstInvoiceUrl(Subscription $sub): ?string
    {
        $open = fn () => $sub->payments()->whereIn('status', ['pending', 'overdue'])->whereNotNull('invoice_url')->orderBy('due_date')->value('invoice_url');
        if ($url = $open()) {
            return $url;
        }
        if (! $sub->asaas_subscription_id || ! $this->asaas->configured()) {
            return null;
        }
        try {
            $list = $this->asaas->subscriptionPayments($sub->asaas_subscription_id)['data'] ?? [];
            foreach (is_array($list) ? $list : [] as $data) {
                if (is_array($data) && is_string($data['id'] ?? null) && $data['id'] !== '') {
                    $this->handleWebhook(['event' => 'PAYMENT_CREATED', 'payment' => $data + ['subscription' => $sub->asaas_subscription_id]]);
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return $open();
    }

    /** Desiste do pedido pendente: cancela no Asaas (com as cobranças em aberto) e aqui. */
    public function cancelPending(Subscription $sub): void
    {
        if ($sub->status !== 'pending') {
            return;
        }
        if ($sub->asaas_subscription_id && $this->asaas->configured()) {
            try {
                $this->asaas->cancelSubscription($sub->asaas_subscription_id);
            } catch (\Throwable) {
                // já removida lá: segue
            }
        }
        $sub->update(['status' => 'canceled']);
        $sub->payments()->whereIn('status', ['pending', 'overdue'])->update(['status' => 'canceled']);
    }

    /**
     * 1ª cobrança do pedido paga: o pedido vira a assinatura em vigor, a anterior é cancelada (aqui e no Asaas) e a
     * conta passa para o plano contratado.
     */
    protected function activatePending(Payment $payment): void
    {
        $sub = $payment->subscription()->first();
        if (! $sub || $sub->status !== 'pending') {
            return;
        }
        $account = $sub->account;
        $previous = $account->subscription()->first();
        if ($previous && $previous->id !== $sub->id && $previous->status !== 'canceled') {
            $previous->update(['status' => 'canceled']);
            if ($previous->asaas_subscription_id && $this->asaas->configured()) {
                try {
                    $this->asaas->cancelSubscription($previous->asaas_subscription_id);
                } catch (\Throwable) {
                    // já cancelada/removida lá
                }
            }
        }
        $sub->update(['status' => 'active']);
        $account->update(['plan_id' => $sub->plan_id]);
        ActivityLog::record('checkout_paid', $account, ['plan' => $sub->plan?->name], 'Plano ativado após o pagamento: '.$sub->plan?->name);
    }

    /** Cobrança avulsa. Se o Asaas recusar, a cobrança local não é criada. */
    public function oneOff(Account $account, float $value, string $dueDate, string $description, string $billingType = 'UNDEFINED'): Payment
    {
        $customer = $this->asaas->configured() ? $this->ensureCustomer($account) : null;
        $payment = $account->payments()->create([
            'subscription_id' => $account->subscription?->id,
            'value' => $value,
            'due_date' => $dueDate,
            'status' => 'pending',
            'billing_type' => $billingType,
            'description' => $description,
        ]);
        if ($customer) {
            try {
                $remote = $this->asaas->createPayment([
                    'customer' => $customer,
                    'billingType' => $billingType,
                    'value' => round($value, 2),
                    'dueDate' => $dueDate,
                    'description' => $description,
                    'externalReference' => 'pay:'.$payment->id,
                ]);
                $payment->update(['asaas_payment_id' => $this->remoteId($remote), 'invoice_url' => $remote['invoiceUrl'] ?? null]);
            } catch (\Throwable $e) {
                $payment->delete();
                throw $e;
            }
        }

        return $payment;
    }

    public function cancelPayment(Payment $payment): void
    {
        if (! in_array($payment->status, ['pending', 'overdue'], true)) {
            throw new RuntimeException('Só cobranças pendentes ou vencidas podem ser canceladas.');
        }
        if ($payment->asaas_payment_id && $this->asaas->configured()) {
            $this->asaas->cancelPayment($payment->asaas_payment_id);
        }
        $from = $payment->status;
        $payment->update(['status' => 'canceled']);
        if ($from === 'overdue') {
            $this->settle($payment);
        }
    }

    public function markPaid(Payment $payment): void
    {
        if (! in_array($payment->status, ['pending', 'overdue'], true)) {
            throw new RuntimeException('Só cobranças pendentes ou vencidas podem ser marcadas como pagas.');
        }
        if ($payment->asaas_payment_id && $this->asaas->configured()) {
            $this->asaas->receiveInCash($payment->asaas_payment_id, (float) $payment->value);
        }
        $payment->update(['status' => 'received', 'paid_at' => now()]);
        $this->activatePending($payment);
        $this->settle($payment);
    }

    /**
     * Processa o webhook do Asaas (eventos PAYMENT_*). Idempotente: o mesmo evento entregue de novo, ou fora
     * de ordem, não duplica a cobrança nem faz o status voltar (ex.: paga → vencida). Eventos desconhecidos
     * ou incompletos são ignorados sem erro (o Asaas pausa a fila quando recebe erros).
     */
    public function handleWebhook(array $payload): void
    {
        $event = is_string($payload['event'] ?? null) ? $payload['event'] : '';
        $data = $payload['payment'] ?? null;
        if (! str_starts_with($event, 'PAYMENT_') || ! is_array($data) || ! is_string($data['id'] ?? null) || $data['id'] === '') {
            return;
        }

        // Entregas simultâneas da mesma cobrança não criam duas cópias.
        Cache::lock('asaas-webhook:'.$data['id'], 30)->block(15, fn () => $this->applyPaymentEvent($event, $data));
    }

    protected function applyPaymentEvent(string $event, array $data): void
    {
        $remoteStatus = is_string($data['status'] ?? null) ? $data['status'] : '';
        $target = ($data['deleted'] ?? false) === true ? 'canceled' : (self::EVENT_STATUS[$event] ?? self::REMOTE_STATUS[$remoteStatus] ?? null);

        $payment = Payment::where('asaas_payment_id', $data['id'])->first() ?? $this->linkLocalPayment($data) ?? $this->mirrorPayment($data);
        if (! $payment) {
            return;
        }

        $from = $payment->status;
        $to = $target && $this->canTransition($from, $target, $event) ? $target : $from;
        $changes = [];
        if (is_numeric($data['value'] ?? null)) {
            $changes['value'] = round((float) $data['value'], 2);
        }
        if ($due = $this->date($data['dueDate'] ?? null)) {
            $changes['due_date'] = $due;
        }
        if (is_string($data['invoiceUrl'] ?? null) && $data['invoiceUrl'] !== '') {
            $changes['invoice_url'] = $data['invoiceUrl'];
        }
        if (! $payment->subscription_id && ($sub = $this->findSubscription($data)) && (int) $sub->account_id === (int) $payment->account_id) {
            $changes['subscription_id'] = $sub->id;
        }
        if ($to !== $from) {
            $changes['status'] = $to;
            if ($to === 'received') {
                $changes['paid_at'] = $this->date($data['paymentDate'] ?? null) ?? $this->date($data['clientPaymentDate'] ?? null) ?? now();
            } elseif (in_array($to, ['pending', 'overdue'], true)) {
                $changes['paid_at'] = null;
            }
        }
        $payment->update($changes);

        if ($to === $from) {
            return;
        }
        if ($to === 'received') {
            $this->activatePending($payment);
        }
        if ($to === 'overdue') {
            $sub = $payment->subscription;
            if ($sub?->status === 'active') {
                $sub->update(['status' => 'overdue']);
            }
        } elseif ($from === 'overdue' || $to === 'received') {
            $this->settle($payment);
        }
    }

    /**
     * Pago tem precedência: paga só muda para estornada (ou volta a pendente se a baixa em dinheiro foi desfeita);
     * estornada é final; cancelada só volta com PAYMENT_RESTORED.
     */
    protected function canTransition(string $from, string $to, string $event): bool
    {
        return match ($from) {
            'received' => $to === 'refunded' || ($to === 'pending' && $event === 'PAYMENT_RECEIVED_IN_CASH_UNDONE'),
            'refunded' => false,
            'canceled' => $event === 'PAYMENT_RESTORED' && in_array($to, ['pending', 'overdue'], true),
            default => true,
        };
    }

    /** Cobrança criada aqui (externalReference "pay:ID") cujo webhook chegou antes de gravarmos o id do Asaas. */
    protected function linkLocalPayment(array $data): ?Payment
    {
        $ref = is_string($data['externalReference'] ?? null) ? $data['externalReference'] : '';
        if (! preg_match('/^pay:(\d+)$/', $ref, $m)) {
            return null;
        }
        $payment = Payment::whereKey((int) $m[1])->whereNull('asaas_payment_id')->first();
        if (! $payment || ! $this->sameCustomer($payment->account, $data)) {
            return null;
        }
        $payment->update(['asaas_payment_id' => $data['id']]);

        return $payment;
    }

    /** Cobrança gerada pelo Asaas (ex.: mensalidade da assinatura) que ainda não existe aqui. */
    protected function mirrorPayment(array $data): ?Payment
    {
        $due = $this->date($data['dueDate'] ?? null);
        if (! $due || ! is_numeric($data['value'] ?? null)) {
            return null;
        }
        $sub = $this->findSubscription($data);
        $customer = is_string($data['customer'] ?? null) && $data['customer'] !== '' ? $data['customer'] : null;
        $accountId = $sub?->account_id ?? ($customer ? Account::where('asaas_customer_id', $customer)->value('id') : null);
        if (! $accountId) {
            return null;
        }

        return Payment::create([
            'account_id' => $accountId,
            'subscription_id' => $sub?->id,
            'value' => round((float) $data['value'], 2),
            'due_date' => $due,
            'status' => 'pending',
            'billing_type' => is_string($data['billingType'] ?? null) ? $data['billingType'] : 'UNDEFINED',
            'description' => is_string($data['description'] ?? null) ? mb_substr($data['description'], 0, 255) : null,
            'invoice_url' => is_string($data['invoiceUrl'] ?? null) ? $data['invoiceUrl'] : null,
            'asaas_payment_id' => $data['id'],
        ]);
    }

    protected function findSubscription(array $data): ?Subscription
    {
        $remote = is_string($data['subscription'] ?? null) && $data['subscription'] !== '' ? $data['subscription'] : null;
        if ($remote && ($sub = Subscription::where('asaas_subscription_id', $remote)->first())) {
            return $sub;
        }
        // Assinatura criada aqui (externalReference "sub:ID") antes de gravarmos o id do Asaas.
        $ref = is_string($data['externalReference'] ?? null) ? $data['externalReference'] : '';
        if ($remote && preg_match('/^sub:(\d+)$/', $ref, $m)) {
            $sub = Subscription::whereKey((int) $m[1])->whereNull('asaas_subscription_id')->first();
            if ($sub && $this->sameCustomer($sub->account, $data)) {
                return $sub;
            }
        }

        return null;
    }

    /** O cliente do evento precisa ser o da conta local (nada de vincular cobrança de uma conta a outra). */
    protected function sameCustomer(?Account $account, array $data): bool
    {
        return $account && $account->asaas_customer_id && ($data['customer'] ?? null) === $account->asaas_customer_id;
    }

    protected function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? substr($value, 0, 10) : null;
    }

    protected function remoteId(array $remote): string
    {
        $id = $remote['id'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Asaas: resposta sem identificador do registro.');
        }

        return $id;
    }

    /** Suspende contas com cobrança vencida há mais de N dias (0 = desligado). Nunca suspende a conta da equipe do Superadmin. */
    public function suspendOverdue(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }
        $limit = Carbon::parse(Dates::today())->subDays($days)->toDateString();
        // Cobrança de pedido ainda não pago (contratação online abandonada) não suspende: o plano nem mudou.
        $ids = Payment::where('status', 'overdue')->whereDate('due_date', '<', $limit)
            ->where(fn ($q) => $q->whereNull('subscription_id')->orWhereHas('subscription', fn ($s) => $s->where('status', '<>', 'pending')))
            ->distinct()->pluck('account_id');
        $count = 0;
        Account::whereIn('id', $ids)->where('status', 'active')
            ->whereDoesntHave('users', fn ($q) => $q->where('is_superadmin', true))
            ->get()
            ->each(function (Account $a) use (&$count) {
                $at = now()->startOfSecond();
                $a->update([
                    'status' => 'suspended',
                    'suspended_at' => $at,
                    'settings' => array_merge($a->settings ?? [], [self::SUSPENSION_MARK => $at->toIso8601String()]),
                ]);
                ActivityLog::record('suspended_overdue', $a, [], 'Suspensa automaticamente por inadimplência');
                $count++;
            });

        return $count;
    }

    /** Depois de uma cobrança vencida deixar de estar em aberto: assinatura volta a ativa e a conta é reativada se quitou tudo. */
    protected function settle(Payment $payment): void
    {
        $sub = $payment->subscription;
        if ($sub?->status === 'overdue' && ! $sub->payments()->where('status', 'overdue')->exists()) {
            $sub->update(['status' => 'active']);
        }
        $this->reactivateIfClear($payment->account);
    }

    /** Só desfaz a suspensão automática; conta suspensa manualmente pelo Superadmin continua suspensa. */
    protected function reactivateIfClear(?Account $account): void
    {
        if (! $account || $account->trashed() || $account->status !== 'suspended' || ! $account->suspended_at) {
            return;
        }
        if ($account->setting(self::SUSPENSION_MARK) !== $account->suspended_at->toIso8601String()) {
            return;
        }
        if ($account->payments()->where('status', 'overdue')->exists()) {
            return;
        }
        $settings = $account->settings ?? [];
        unset($settings[self::SUSPENSION_MARK]);
        $account->update(['status' => 'active', 'suspended_at' => null, 'settings' => $settings]);
        ActivityLog::record('reactivated_paid', $account, [], 'Reativada automaticamente após quitar as cobranças vencidas');
    }
}

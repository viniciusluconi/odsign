<?php

namespace App\Services\Billing;

use App\Jobs\ChargeUsageInvoice;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\SavedCard;
use App\Models\UsageInvoice;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Dates;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Cobra a fatura do uso no cartão guardado (billing:usage-charge, a cada 10 minutos, pela fila): às 9h do dia 1º e, recusada, nos dias 3
 * e 7, quando o cartão muda ou quando a pessoa pede.
 *
 * Uma fatura é uma cobrança no Asaas, para sempre: ela é criada primeiro, com a nossa referência, e paga depois, só com o código do cartão.
 * Quem diz se foi paga é a situação dela lá, nunca o erro da resposta: "recusado" e "já paga" voltam iguais. Sem resposta, a cobrança pode
 * ter sido paga: espera WAIT_MINUTES e confere antes de tentar de novo (docs/modulos/pague-pelo-uso.md, o que o sandbox mostrou).
 */
class UsageCharging
{
    /** Resultado de uma tentativa. */
    public const PAID = 'paid';

    public const DECLINED = 'declined';

    public const WAITING = 'waiting';

    public const SKIPPED = 'skipped';

    /** Espera antes de conferir a tentativa que ficou sem resposta; dobra a cada uma seguida, até 6 horas. */
    public const WAIT_MINUTES = 10;

    /** Dias depois do fechamento em que o cartão recusado é tentado de novo: 3 e 7 do mês. */
    public const RETRY_DAYS = [2, 6];

    /** Faltas de resposta seguidas até a equipe ser avisada. */
    protected const STUCK = 3;

    public function __construct(protected BillingService $billing, protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= AsaasClient::fromConfig();
    }

    /** Às 9h de Brasília de hoje; depois disso, agora. */
    public static function morning(): CarbonInterface
    {
        return max(now(), now(Dates::tz())->setTime(9, 0)->utc());
    }

    /** As que estão na hora vão para a fila, uma por uma. */
    public function due(): int
    {
        return UsageInvoice::where('status', 'open')->where('next_attempt_at', '<=', now())->orderBy('id')->pluck('id')
            ->each(fn (int $id) => Bus::dispatch(new ChargeUsageInvoice($id)))->count();
    }

    /**
     * Uma tentativa. $now: alguém pediu na tela, fora da hora marcada. $quiet: a recusa aparece na tela de quem paga, e nenhum aviso sai;
     * pedida pela equipe, o cliente é avisado.
     */
    public function attempt(int $invoiceId, bool $now = false, ?bool $quiet = null): string
    {
        $lock = Cache::lock('usage-charge:'.$invoiceId, 240);
        if (! $lock->get()) {
            return self::WAITING;
        }
        try {
            return $this->run($invoiceId, $now, $quiet ?? $now);
        } finally {
            $lock->release();
        }
    }

    /**
     * A equipe dispensa a fatura em aberto: a cobrança sai do Asaas, e nada mais é cobrado por ela. A que já foi paga lá, ou que pode ter
     * sido, não é dispensada.
     *
     * @throws RuntimeException com a mensagem para a equipe
     */
    public function waive(UsageInvoice $invoice): void
    {
        $lock = Cache::lock('usage-charge:'.$invoice->id, 240);
        if (! $lock->get()) {
            throw new RuntimeException('Esta fatura está sendo cobrada agora. Tente de novo em alguns minutos.');
        }
        try {
            $invoice->refresh()->load(['account', 'payment']);
            if ($invoice->status !== 'open') {
                throw new RuntimeException('Só uma fatura em aberto pode ser dispensada.');
            }
            if ($payment = $invoice->payment) {
                $state = $payment->asaas_payment_id && $invoice->attempted_at && $this->asaas->configured() ? $this->look($invoice, $payment) : null;
                if ($state !== null) {
                    throw new RuntimeException($state === self::PAID ? 'Esta fatura acabou de ser paga.' : 'O Asaas ainda não confirmou se esta fatura foi paga. Tente de novo em alguns minutos.');
                }
                $this->billing->cancelPayment($payment->refresh());
            }
            // Paga enquanto a cobrança era cancelada: vale o pagamento.
            if ($invoice->refresh()->status === 'paid') {
                throw new RuntimeException('Esta fatura acabou de ser paga.');
            }
            // O cancelamento da cobrança já pode ter dispensado a fatura.
            $this->mark($invoice, ['status' => 'waived', 'result' => null, 'next_attempt_at' => null]);
            ActivityLog::record('usage_waived', $invoice->account, ['invoice' => $invoice->id, 'total' => (float) $invoice->total], $invoice->activityLabel().', de R$ '.number_format((float) $invoice->total, 2, ',', '.'));
        } finally {
            $lock->release();
        }
    }

    protected function run(int $id, bool $now, bool $quiet): string
    {
        $invoice = UsageInvoice::with(['account', 'payment'])->find($id);
        if (! $invoice?->account || $invoice->status !== 'open') {
            return $invoice?->status === 'paid' ? self::PAID : self::SKIPPED;
        }
        if (! $now && (! $invoice->next_attempt_at || $invoice->next_attempt_at->isFuture())) {
            return self::SKIPPED;
        }
        if (! $this->asaas->configured()) {
            $this->mark($invoice, ['next_attempt_at' => now()->addHour()]);
            app(PlatformAlerts::class)->usage('off', now()->format('o-W'));

            return self::WAITING;
        }
        // Sem resposta há pouco: o pagamento ainda pode aparecer lá.
        if ($invoice->result === 'sent' && $invoice->attempted_at?->gt(now()->subMinutes(self::WAIT_MINUTES))) {
            return self::WAITING;
        }
        // Se este processo morrer no meio, a rotina volta a ela.
        $this->mark($invoice, ['next_attempt_at' => now()->addMinutes(self::WAIT_MINUTES)]);
        try {
            $payment = $this->charge($invoice);
        } catch (AsaasRequestException $e) {
            return $this->hold($invoice, $e);
        } catch (\PDOException $e) {
            throw $e;
        } catch (RuntimeException) {
            // Sem resposta agora ou há poucos minutos (confirmPayment): não se sabe se ela foi criada.
            return $this->unanswered($invoice);
        }
        if ($invoice->attempted_at && ($state = $this->look($invoice, $payment)) !== null) {
            return $state;
        }
        $card = SavedCard::where('account_id', $invoice->account_id)->where('asaas_customer_id', $invoice->account->asaas_customer_id)->first();
        if (! $card) {
            return $this->declined($invoice, $payment, 'no_card', $quiet);
        }
        $this->mark($invoice, ['result' => 'sent', 'attempted_at' => now(), 'next_attempt_at' => now()->addMinutes(self::WAIT_MINUTES)]);
        try {
            $data = $this->asaas->payWithToken($payment->asaas_payment_id, $card->token);
        } catch (AsaasUncertainException) {
            return $this->unanswered($invoice);
        } catch (AsaasRequestException $e) {
            // 400 é a resposta da recusa e também a da cobrança que já foi paga.
            return $e->status === 400 ? $this->look($invoice, $payment) ?? $this->declined($invoice, $payment, 'declined', $quiet) : $this->hold($invoice, $e);
        }

        return $this->apply($invoice, $data) ?? self::WAITING;
    }

    /** A cobrança da fatura no Asaas, criada se ainda não existe. Repetir acha a mesma pela referência, em vez de criar outra. */
    protected function charge(UsageInvoice $invoice): Payment
    {
        $account = $invoice->account;
        if ($invoice->payment?->asaas_payment_id) {
            return $invoice->payment;
        }
        $customer = $this->billing->ensureCustomer($account);
        $payment = $invoice->payment;
        if ($payment && $this->billing->confirmPayment($payment)) {
            return $payment->refresh();
        }
        $payment ??= DB::transaction(function () use ($account, $invoice) {
            Account::lockForBilling($account->id);
            // Fora da assinatura: a mensalidade do plano tem a cobrança dela, e o atraso de uma não marca a outra.
            $new = $account->payments()->create(['value' => $invoice->total, 'due_date' => Dates::today(), 'description' => $invoice->description(), 'billing_type' => 'CREDIT_CARD', 'status' => 'pending']);
            $new->update(['asaas_reference' => 'pay:'.$new->id]);
            $invoice->update(['payment_id' => $new->id]);

            return $new;
        });
        $invoice->setRelation('payment', $payment);
        // Criada num dia e só aceita noutro: o Asaas não recebe vencimento passado.
        if ($payment->due_date->toDateString() < Dates::today()) {
            $payment->update(['due_date' => Dates::today()]);
        }
        $remote = $this->asaas->createPayment([
            'customer' => $customer,
            'billingType' => 'CREDIT_CARD',
            'value' => (float) $payment->value,
            'dueDate' => $payment->due_date->toDateString(),
            'description' => $payment->description,
            'externalReference' => $payment->asaas_reference,
        ]);
        $payment->update(['asaas_payment_id' => $remote['id'], 'invoice_url' => $remote['invoiceUrl'] ?? null]);

        return $payment;
    }

    /** Como a cobrança está no Asaas agora; null: segue em aberto e pode ser paga. */
    protected function look(UsageInvoice $invoice, Payment $payment): ?string
    {
        try {
            return $this->apply($invoice, $this->asaas->getPayment($payment->asaas_payment_id));
        } catch (AsaasRequestException) {
            return $this->unanswered($invoice);
        }
    }

    /**
     * Grava a situação que o Asaas informou, como o webhook dela gravaria (a fatura acompanha: UsageInvoice::follow). Null: em aberto.
     *
     * @param  array<string, mixed>  $data
     */
    protected function apply(UsageInvoice $invoice, array $data): ?string
    {
        $this->billing->handleWebhook(['event' => 'PAYMENT_UPDATED', 'payment' => $data]);
        $status = $invoice->refresh()->status;
        if ($status !== 'open') {
            return $status === 'paid' ? self::PAID : self::SKIPPED;
        }
        // Em análise pelo Asaas: o resultado chega pelo webhook, e a rotina confere de hora em hora.
        if (($data['status'] ?? null) === 'AWAITING_RISK_ANALYSIS') {
            $this->mark($invoice, ['result' => 'review', 'next_attempt_at' => now()->addHour()]);

            return self::WAITING;
        }

        return null;
    }

    /** Sem resposta: nada se sabe, e a próxima tentativa começa pela consulta. */
    protected function unanswered(UsageInvoice $invoice): string
    {
        $doubts = $invoice->doubts + 1;
        $this->mark($invoice, ['doubts' => $doubts, 'next_attempt_at' => now()->addMinutes(min(360, self::WAIT_MINUTES * 2 ** min(6, $doubts - 1)))]);
        if ($doubts === self::STUCK) {
            app(PlatformAlerts::class)->usage('unanswered', $invoice->id.':'.Dates::today(), $this->about($invoice));
        }

        return self::WAITING;
    }

    /** Recusa do Asaas que não é do cartão (cadastro, chave da API, limite de pedidos): a pessoa não tem o que fazer; a equipe, sim. */
    protected function hold(UsageInvoice $invoice, AsaasRequestException $e): string
    {
        if (! $e->refused()) {
            return $this->unanswered($invoice);
        }
        Log::warning('Fatura do uso recusada pelo Asaas', ['invoice' => $invoice->id, 'status' => $e->status, 'reason' => $e->getMessage()]);
        $this->mark($invoice, ['result' => null, 'next_attempt_at' => now()->addHours(6)]);
        app(PlatformAlerts::class)->usage('refused', $invoice->id.':'.Dates::today(), $this->about($invoice) + ['error' => mb_substr($e->getMessage(), 0, 200)]);

        return self::WAITING;
    }

    /** Cartão recusado, ou nenhum guardado: a fatura segue em aberto, o Pix é liberado nela e a próxima tentativa fica marcada. */
    protected function declined(UsageInvoice $invoice, Payment $payment, string $why, bool $quiet): string
    {
        $next = self::retryAt($invoice);
        $this->mark($invoice, ['result' => $why, 'attempts' => $invoice->attempts + 1, 'doubts' => 0, 'next_attempt_at' => $next]);
        $this->openPix($payment);
        ActivityLog::record('usage_declined', $invoice->account, ['invoice' => $invoice->id, 'total' => (float) $invoice->total, 'next' => $next?->toIso8601String()],
            $invoice->activityLabel().': '.($why === 'no_card' ? 'sem cartão guardado' : 'cartão recusado').($next ? ', nova tentativa em '.Dates::date($next) : ', sem nova tentativa marcada'), true);
        if (! $quiet) {
            app(AccountAlerts::class)->usageDeclined($invoice, $payment, $next);
        }
        if (! $next) {
            app(PlatformAlerts::class)->usage('declined', (string) $invoice->id, $this->about($invoice));
        }

        return self::DECLINED;
    }

    /** A próxima data de RETRY_DAYS, às 9h, contada do fechamento; null depois da última. */
    protected static function retryAt(UsageInvoice $invoice): ?CarbonInterface
    {
        $closed = Dates::local($invoice->closed_at)->startOfDay();
        foreach (self::RETRY_DAYS as $days) {
            $at = $closed->copy()->addDays($days)->setTime(9, 0);
            if ($at->toDateString() > Dates::today()) {
                return $at->utc();
            }
        }

        return null;
    }

    /**
     * A cobrança no cartão não aceita Pix até mudar de forma. Em aberto, basta a forma; vencida, o Asaas exige um vencimento novo, e por
     * isso ela muda logo na primeira recusa, no dia do vencimento.
     */
    public function openPix(Payment $payment): bool
    {
        if ($payment->billing_type !== 'CREDIT_CARD') {
            return true;
        }
        $late = $payment->status === 'overdue' || $payment->due_date->toDateString() < Dates::today();
        try {
            $this->asaas->updatePayment($payment->asaas_payment_id, ['billingType' => 'UNDEFINED'] + ($late ? ['dueDate' => Dates::today(), 'value' => (float) $payment->value] : []));
        } catch (AsaasRequestException $e) {
            Log::warning('Pix não liberado na fatura do uso', ['payment' => $payment->id, 'reason' => $e->getMessage()]);

            return false;
        }
        $payment->update(['billing_type' => 'UNDEFINED']);

        return true;
    }

    /** O cartão mudou: as faturas em aberto são cobradas nele agora, menos a que ainda espera a resposta do outro. */
    public function retryWithNewCard(Account $account): int
    {
        $ids = UsageInvoice::where('account_id', $account->id)->where('status', 'open')->where(fn ($q) => $q->whereNull('result')->orWhereNotIn('result', ['sent', 'review']))->pluck('id');
        // A que ainda espera as 9h do dia 1º continua esperando.
        UsageInvoice::whereKey($ids)->where(fn ($q) => $q->where('attempts', '>', 0)->orWhereNull('next_attempt_at'))->update(['next_attempt_at' => now(), 'doubts' => 0]);
        UsageInvoice::whereKey($ids)->where('next_attempt_at', '<=', now())->pluck('id')->each(fn (int $id) => rescue(fn () => Bus::dispatch(new ChargeUsageInvoice($id))));

        return $ids->count();
    }

    /** @return array{account: string|null, month: string, total: float} */
    protected function about(UsageInvoice $invoice): array
    {
        return ['account' => $invoice->account?->name, 'month' => $invoice->month->format('Y-m'), 'total' => (float) $invoice->total];
    }

    /** Só enquanto a fatura está em aberto: o webhook pode tê-la pago neste instante. @param  array<string, mixed>  $changes */
    protected function mark(UsageInvoice $invoice, array $changes): void
    {
        UsageInvoice::whereKey($invoice->id)->where('status', 'open')->update($changes);
        $invoice->forceFill($changes)->syncOriginal();
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Support\Dates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Assinatura da conta. Situações: active, overdue, canceled, courtesy, pending (pedido da contratação online aguardando o
 * 1º pagamento) e trial (teste grátis do plano, sem cobrança, até trial_ends_at; previous_plan_id é o plano para onde a
 * conta volta se não assinar). Cancelada pelo cliente (PlanCancellation): canceled_at preenchido, a renovação já saiu do
 * Asaas e ela continua em vigor (active) até ends_at, o último dia do período pago; no dia seguinte, o agendador encerra.
 */
class Subscription extends Model
{
    use LogsActivity;

    public const STATUS_LABELS = ['active' => 'Ativa', 'overdue' => 'Inadimplente', 'canceled' => 'Cancelada', 'courtesy' => 'Cortesia', 'pending' => 'Aguardando pagamento', 'trial' => 'Teste grátis'];

    protected $fillable = ['account_id', 'plan_id', 'previous_plan_id', 'status', 'value', 'discount', 'coupon_id', 'coupon_discount', 'courtesy', 'billing_type', 'next_due_date', 'trial_ends_at', 'trial_reminded_at', 'canceled_at', 'ends_at', 'ending_reminded_at', 'asaas_subscription_id', 'origin', 'next_plan_id', 'next_plan_on', 'next_value', 'next_discount', 'next_billing_type', 'kept_limits'];

    /**
     * value: preço de tabela por ciclo; discount: desconto total por ciclo (o do plano mais o do cupom); coupon_id e
     * coupon_discount: o cupom da contratação online e a parte dele no desconto (App\Services\Billing\Coupons). O cupom
     * vale enquanto a assinatura existir: trocar de plano ou de ciclo é uma contratação nova, sem ele.
     */
    protected $casts = ['value' => 'decimal:2', 'discount' => 'decimal:2', 'coupon_discount' => 'decimal:2', 'courtesy' => 'boolean', 'next_due_date' => 'date', 'trial_ends_at' => 'date', 'trial_reminded_at' => 'datetime', 'canceled_at' => 'datetime', 'ends_at' => 'date', 'ending_reminded_at' => 'datetime', 'origin' => 'array', 'next_plan_on' => 'date', 'next_value' => 'decimal:2', 'next_discount' => 'decimal:2', 'kept_limits' => 'array'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Plano menor que começa em next_plan_on (App\Services\Billing\PlanChange). */
    public function nextPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'next_plan_id');
    }

    /** Cupom da contratação online (também o excluído depois: a assinatura segue com o desconto da época). */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** Dias que faltam no teste grátis, contando hoje (último dia = 1); null fora do teste. */
    public function trialDaysLeft(): ?int
    {
        if ($this->status !== 'trial' || ! $this->trial_ends_at) {
            return null;
        }

        return max(0, (int) Carbon::parse(Dates::today())->diffInDays($this->trial_ends_at, false) + 1);
    }

    /** Cancelada pelo cliente e ainda em vigor: sem renovação, com o plano até ends_at. */
    public function canceledButActive(): bool
    {
        return $this->canceled_at !== null && in_array($this->status, ['active', 'overdue'], true);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Mensalidades em aberto (a avulsa também fica ligada à assinatura, com a nossa referência). */
    public function openFees(): HasMany
    {
        return $this->payments()->whereNull('asaas_reference')->whereNotNull('asaas_payment_id')->whereIn('status', ['pending', 'overdue']);
    }

    /**
     * Vencimento da próxima mensalidade a pagar: o período já pago vai até ele. O Asaas gera cada uma 40 dias antes, e, com duas em
     * aberto, next_due_date já é o da segunda: vale a primeira.
     */
    public function paidUntil(): ?string
    {
        $open = $this->openFees()->min('due_date');

        return collect([$open ? substr((string) $open, 0, 10) : null, $this->next_due_date?->toDateString()])->filter()->min();
    }

    /** Limites de antes, já pagos, que o plano deixou de ter: valem até a renovação (PlanLimits). @return array<string, int|null> */
    public function keptLimits(): array
    {
        return ($this->kept_limits['until'] ?? '') > Dates::today() ? (array) $this->kept_limits['limits'] : [];
    }

    /** Valor cobrado por ciclo, em centavos (preço de tabela menos o desconto; cortesia não cobra). */
    public function effectiveValue(): float
    {
        return $this->courtesy ? 0.0 : round(max(0, (float) $this->value - (float) $this->discount), 2);
    }

    public function activityLabel(): string
    {
        return 'Assinatura #'.$this->id;
    }
}

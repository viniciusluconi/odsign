<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobrança da conta: mensalidade gerada pelo Asaas (espelhada pelo webhook) ou avulsa criada pela equipe. A avulsa leva em
 * `asaas_reference` a referência com que foi mandada ao Asaas ("pay:ID"); as que só existem aqui não têm referência nem id.
 * `overdue_warned_at`: quando saiu o aviso de que os envios da conta vão parar por causa dela.
 */
class Payment extends Model
{
    use HasNumericKey, LogsActivity;

    public const STATUS_LABELS = ['pending' => 'Pendente', 'received' => 'Paga', 'overdue' => 'Vencida', 'canceled' => 'Cancelada', 'refunded' => 'Estornada'];

    protected $fillable = ['account_id', 'subscription_id', 'value', 'due_date', 'status', 'billing_type', 'description', 'invoice_url', 'asaas_payment_id', 'asaas_reference', 'paid_at'];

    protected $casts = ['value' => 'decimal:2', 'due_date' => 'date', 'paid_at' => 'datetime', 'overdue_warned_at' => 'datetime'];

    protected static function booted(): void
    {
        // Paga, reaberta ou com outro vencimento: se vencer de novo, o aviso também sai de novo.
        static::updating(function (Payment $payment) {
            if ($payment->isDirty(['status', 'due_date'])) {
                $payment->overdue_warned_at = null;
            }
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Cobranças que a conta deve: fora as de um pedido que ainda não foi pago, as mensalidades de uma assinatura já
     * cancelada (o plano não vale mais, e elas estão saindo do Asaas) e a avulsa que o Asaas ainda não confirmou. A avulsa
     * conta sempre, também depois de trocar de plano, e a que só existe aqui.
     */
    public function scopeOwed(Builder $query): Builder
    {
        $confirmed = fn (Builder $q) => $q->whereNotNull('asaas_payment_id')->orWhereNull('asaas_reference');
        $oneOff = fn (Builder $q) => $q->whereNotNull('asaas_reference')->orWhereNull('asaas_payment_id');

        return $query->where($confirmed)->where(fn (Builder $q) => $q->whereNull('subscription_id')
            ->orWhereHas('subscription', fn (Builder $s) => $s->whereNotIn('status', ['pending', 'canceled']))
            ->orWhere(fn (Builder $o) => $o->where($oneOff)->whereHas('subscription', fn (Builder $s) => $s->where('status', 'canceled'))));
    }

    /** Mensalidade da assinatura. A avulsa também fica ligada a ela, mas leva a nossa referência. */
    public function isFee(): bool
    {
        return $this->subscription_id !== null && $this->asaas_reference === null;
    }

    /** Avulsa (criada pela equipe), e não mensalidade do plano: tem a nossa referência ou só existe aqui. */
    public function isOneOff(): bool
    {
        return $this->asaas_reference !== null || $this->asaas_payment_id === null;
    }

    public function isOwed(): bool
    {
        return self::query()->whereKey($this->id)->owed()->exists();
    }

    /** Mandada ao Asaas e sem resposta: não se sabe se ela existe lá (BillingService::confirmPayment). */
    public function scopeUnconfirmed(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'overdue'])->whereNull('asaas_payment_id')->whereNotNull('asaas_reference');
    }

    public function isUnconfirmed(): bool
    {
        return in_array($this->status, ['pending', 'overdue'], true) && ! $this->asaas_payment_id && $this->asaas_reference !== null;
    }

    /** Está no Asaas, ou foi mandada e ainda não se sabe. A que só existe aqui não tem o id nem a referência. */
    public function inAsaas(): bool
    {
        return $this->asaas_payment_id !== null || $this->asaas_reference !== null;
    }

    public function activityLabel(): string
    {
        return 'Cobrança #'.$this->id.' R$ '.number_format((float) $this->value, 2, ',', '.');
    }
}

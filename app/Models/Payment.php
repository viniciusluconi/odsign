<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobrança da conta: mensalidade gerada pelo Asaas (espelhada pelo webhook) ou avulsa criada pela equipe. A avulsa leva em
 * `asaas_reference` a referência com que foi mandada ao Asaas ("pay:ID"); as que só existem aqui não têm referência nem id.
 */
class Payment extends Model
{
    use LogsActivity;

    public const STATUS_LABELS = ['pending' => 'Pendente', 'received' => 'Paga', 'overdue' => 'Vencida', 'canceled' => 'Cancelada', 'refunded' => 'Estornada'];

    protected $fillable = ['account_id', 'subscription_id', 'value', 'due_date', 'status', 'billing_type', 'description', 'invoice_url', 'asaas_payment_id', 'asaas_reference', 'paid_at'];

    protected $casts = ['value' => 'decimal:2', 'due_date' => 'date', 'paid_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Cobranças que a conta deve: fora as de um pedido que ainda não foi pago e as mensalidades de uma assinatura já
     * cancelada (o plano não vale mais, e elas estão saindo do Asaas). A avulsa conta sempre, também a que só existe aqui.
     */
    public function scopeOwed(Builder $query): Builder
    {
        $status = fn (string $not, array $list) => fn (Builder $s) => $s->{$not}('status', $list);

        return $query->where(fn (Builder $q) => $q->whereNull('subscription_id')
            ->orWhereHas('subscription', $status('whereNotIn', ['pending', 'canceled']))
            ->orWhere(fn (Builder $o) => $o->whereHas('subscription', $status('whereIn', ['canceled']))
                ->where(fn (Builder $oneOff) => $oneOff->whereNotNull('asaas_reference')->orWhereNull('asaas_payment_id'))));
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

    public function activityLabel(): string
    {
        return 'Cobrança #'.$this->id.' R$ '.number_format((float) $this->value, 2, ',', '.');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uso confirmado de um cupom: gravado quando o pagamento da contratação com o cupom é confirmado (o pedido vira a
 * assinatura em vigor). Um por conta e cupom (índice único). discount: desconto do cupom por ciclo; value: o valor
 * cobrado por ciclo, com o desconto do plano e o do cupom.
 */
class CouponRedemption extends Model
{
    protected $fillable = ['coupon_id', 'account_id', 'subscription_id', 'plan_id', 'discount', 'value', 'redeemed_at'];

    protected $casts = ['discount' => 'decimal:2', 'value' => 'decimal:2', 'redeemed_at' => 'datetime'];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class)->withTrashed();
    }
}

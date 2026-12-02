<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recompensa da indicação: 1 mês grátis para quem indicou (role referrer) e para quem se cadastrou pelo link (referred).
 * status: pending (aguardando a próxima mensalidade de um plano pago), applied (a mensalidade payment_id saiu grátis;
 * no plano anual, com o valor de um mês descontado: amount) ou revoked (o pagamento do indicado foi estornado antes).
 */
class ReferralReward extends Model
{
    protected $fillable = ['referral_id', 'account_id', 'role', 'status', 'payment_id', 'amount', 'applied_at'];

    protected $casts = ['amount' => 'decimal:2', 'applied_at' => 'datetime'];

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}

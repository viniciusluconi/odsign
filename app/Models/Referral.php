<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Indicação (programa Indique e ganhe, App\Services\Billing\Referrals): a conta que se cadastrou pelo link de outra. Uma
 * por conta indicada (índice único). status: signed_up (cadastrou-se), qualified (1º pagamento, recompensas concedidas),
 * blocked (a mesma pessoa ou empresa: reason) ou revoked (o pagamento que valeu foi estornado).
 */
class Referral extends Model
{
    public const STATUSES = ['signed_up' => 'Cadastrou-se', 'qualified' => 'Pagou', 'blocked' => 'Não vale', 'revoked' => 'Estornado'];

    /** Por que a indicação não vale (Referrals::sameOwner). */
    public const REASONS = ['same_account' => 'a própria conta', 'document' => 'mesmo CPF ou CNPJ', 'email' => 'mesmo e-mail', 'domain' => 'mesmo domínio de e-mail', 'phone' => 'mesmo celular'];

    protected $fillable = ['referrer_account_id', 'referred_account_id', 'code', 'status', 'reason', 'payment_id', 'qualified_at'];

    protected $casts = ['qualified_at' => 'datetime'];

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'referrer_account_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'referred_account_id');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(ReferralReward::class);
    }
}

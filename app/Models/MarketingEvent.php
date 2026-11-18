<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marco de uma conta no funil (App\Services\Marketing\ConversionTracker): cadastro, ativação, 1º concluído, teste,
 * pedido, pagamento, renovação, cancelamento ou estorno. Um por conta, evento e referência; o valor em centavos.
 */
class MarketingEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['account_id', 'event', 'reference', 'value_cents', 'currency', 'occurred_at'];

    protected $casts = ['value_cents' => 'integer', 'occurred_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }
}

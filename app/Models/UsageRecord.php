<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Envelope enviado que se cobra pelo uso: um por envelope, gravado na transação do envio, com o regime daquele momento (Pague pelo
 * uso ou excedente). Trocar de plano ou excluir o envelope depois não o muda: é dele que sai a fatura do mês.
 */
class UsageRecord extends Model
{
    public const USAGE = 'usage';

    public const OVERAGE = 'overage';

    public $timestamps = false;

    protected $fillable = ['account_id', 'envelope_id', 'kind', 'month', 'sent_at', 'usage_invoice_id'];

    protected $casts = ['month' => 'date', 'sent_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(UsageInvoice::class, 'usage_invoice_id');
    }
}

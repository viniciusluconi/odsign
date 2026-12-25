<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O que conta de um link curto num mês (App\Services\Links\ShortUrls): a criação de um link comum, que gasta o limite do plano ou, no Pague pelo
 * uso, vai para a fatura (charged), e cada mês de um final personalizado cobrado. Fica depois de o link ser excluído, com o código só como
 * hash: é dele que saem a cota e a fatura.
 */
class ShortUrlRecord extends Model
{
    public const LINK = 'link';

    public const CUSTOM = 'custom';

    public const UPDATED_AT = null;

    protected $fillable = ['account_id', 'code_hash', 'kind', 'charged', 'month', 'usage_invoice_id'];

    protected $casts = ['charged' => 'boolean', 'month' => 'date', 'created_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(UsageInvoice::class, 'usage_invoice_id');
    }
}

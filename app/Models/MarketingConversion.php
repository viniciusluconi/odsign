<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um marco do funil a caminho de uma plataforma de anúncio (App\Services\Marketing\ConversionDestinations): pending
 * (aguardando), sent (enviado pela API), exported (já saiu num arquivo de importação), failed (desistiu depois das
 * tentativas) ou skipped (não vai: oposição da conta).
 */
class MarketingConversion extends Model
{
    protected $fillable = ['marketing_event_id', 'destination', 'status', 'attempts', 'last_response', 'sent_at'];

    protected $casts = ['attempts' => 'integer', 'sent_at' => 'datetime'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(MarketingEvent::class, 'marketing_event_id');
    }
}

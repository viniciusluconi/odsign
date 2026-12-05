<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um marco do funil a caminho do Google Ads (App\Services\Marketing\ConversionDestinations): pending (aguardando o
 * arquivo), exported (já saiu no arquivo de importação) ou skipped (não vai: oposição de alguém da conta).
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

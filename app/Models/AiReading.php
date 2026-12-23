<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma leitura do documento pela IA (Preencher com IA): conta no limite do mês da conta e guarda o uso e o custo estimado.
 * Nunca guarda nada do documento nem da resposta (as sugestões ficam em envelopes.ai_extraction até o envio).
 */
class AiReading extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['cost_usd' => 'float'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }
}

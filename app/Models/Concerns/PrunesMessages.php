<?php

namespace App\Models\Concerns;

use App\Models\Envelope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;

/**
 * Histórico das mensagens do WhatsApp e do SMS: 1 ano (23/12/2026). As cotas contam só o mês, e o que prova o envio ao
 * signatário está na trilha do envelope. Fica o das mensagens de um envelope ainda em curso: a resposta aos botões da assinatura
 * pelo WhatsApp é ligada a ele.
 */
trait PrunesMessages
{
    use MassPrunable;

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subYear())
            ->where(fn (Builder $q) => $q->whereNull('envelope_id')->orWhereNotIn('envelope_id', Envelope::withoutGlobalScopes()->whereIn('status', Envelope::IN_PROGRESS)->select('id')));
    }
}

<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;

/**
 * Códigos de verificação (e-mail, SMS e WhatsApp): valem 10 minutos e saem na limpeza diária (model:prune, 04:10). Os 30 dias
 * ficam bem acima dos limites que os contam, por hora e por dia (VerificationCodes e SignupService).
 */
trait PrunesCodes
{
    use MassPrunable;

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(30));
    }
}

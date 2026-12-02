<?php

namespace App\Jobs;

use App\Models\ReferralReward;
use App\Services\Billing\Referrals;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Recompensa da indicação (1 mês grátis) aplicada na próxima mensalidade pelo Asaas (Referrals::apply). Sem mensalidade
 * ainda, a recompensa espera a próxima cobrança gerada (Referrals::retryPending); falha do Asaas tenta de novo pela fila.
 */
class ApplyReferralReward implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 600, 3600, 21600];

    public int $timeout = 120;

    public function __construct(public int $rewardId) {}

    public function handle(Referrals $referrals): void
    {
        if ($reward = ReferralReward::find($this->rewardId)) {
            $referrals->apply($reward);
        }
    }
}

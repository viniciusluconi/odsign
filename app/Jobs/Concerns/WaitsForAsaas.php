<?php

namespace App\Jobs\Concerns;

use App\Services\Billing\AsaasClient;
use App\Services\Notifications\PlatformAlerts;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Bus;

/**
 * Remoção no Asaas com a integração desligada: espera ela voltar, quanto tempo for. O trabalho volta para a fila de hora em
 * hora, sem gastar as tentativas, que são para quando o Asaas não responde, e a equipe é avisada uma vez por semana: o que foi
 * cancelado aqui continua cobrando lá.
 */
trait WaitsForAsaas
{
    /**
     * $again (este mesmo trabalho, novo) fica para depois? Fora da fila não há como esperar: a chamada ao Asaas falha, e quem a
     * fez manda o trabalho para a fila (BillingService::cancelRemote).
     */
    protected function waitsForAsaas(AsaasClient $asaas, self $again): bool
    {
        if ($asaas->configured() || ! $this->job || $this->job instanceof SyncJob) {
            return false;
        }
        Bus::dispatch($again->delay(now()->addHour()));
        app(PlatformAlerts::class)->asaas('removals', now()->format('o-W'));

        return true;
    }
}

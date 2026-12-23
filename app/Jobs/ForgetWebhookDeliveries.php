<?php

namespace App\Jobs;

use App\Services\PersonalTraces;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Apaga as entregas de webhook de um envelope excluído que ainda estavam na fila na hora da exclusão (PersonalTraces). */
class ForgetWebhookDeliveries implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public function __construct(public string $envelopeId, public int $accountId)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(): void
    {
        PersonalTraces::deliveriesOf($this->envelopeId, $this->accountId)?->delete();
    }
}

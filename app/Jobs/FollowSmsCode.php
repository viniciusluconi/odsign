<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Sms\SmsService;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Confere, nos 3 minutos depois do aceite, se um código por SMS chegou; se a operadora não o entregou, o mesmo código sai pela
 * reserva (SmsService::followUp). Uma tentativa só: cada conferência marca a seguinte. O payload vai cifrado: leva o texto com
 * o código.
 */
class FollowSmsCode implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $messageId, public string $text, public int $minutes, public int $step = 0)
    {
        $this->onQueue(Queues::CODES);
    }

    public function handle(SmsService $sms): void
    {
        if ($message = SmsMessage::find($this->messageId)) {
            $sms->followUp($message, $this->text, $this->minutes, $this->step);
        }
    }
}

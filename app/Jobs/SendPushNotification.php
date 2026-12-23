<?php

namespace App\Jobs;

use App\Models\UserNotification;
use App\Services\Push\PushNotifications;
use App\Services\Push\PushUnavailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Push do app do celular, a um aparelho, para um aviso da central de notificações (App\Services\Push\PushNotifications). A falha
 * passageira volta para a fila e, no fim das tentativas, fica só no log: o aviso continua na central do app.
 */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public int $timeout = 60;

    /** @param  int|null  $deviceId  nulo no aviso posto na fila antes desta versão: vale para todos os aparelhos da pessoa */
    public function __construct(public int $notificationId, public ?int $deviceId = null) {}

    public function handle(PushNotifications $push): void
    {
        $notification = UserNotification::with('user')->find($this->notificationId);
        if (! $notification) {
            return;
        }
        if (! isset($this->deviceId)) {
            PushNotifications::queue($notification);

            return;
        }
        try {
            $push->deliver($notification, $this->deviceId);
        } catch (PushUnavailable $e) {
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1]);
            } else {
                Log::warning('Push não entregue.', ['device' => $this->deviceId, 'reason' => $e->getMessage()]);
            }
        }
    }
}

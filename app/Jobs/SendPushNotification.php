<?php

namespace App\Jobs;

use App\Models\UserNotification;
use App\Services\Push\PushNotifications;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Push do app do celular para um aviso da central de notificações (App\Services\Push\PushNotifications). */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public int $timeout = 60;

    public function __construct(public int $notificationId) {}

    public function handle(PushNotifications $push): void
    {
        $notification = UserNotification::with('user')->find($this->notificationId);
        if ($notification) {
            $push->deliver($notification);
        }
    }
}

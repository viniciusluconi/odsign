<?php

namespace App\Services\Push;

use App\Jobs\SendPushNotification;
use App\Models\UserDevice;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationCenter;
use App\Support\MobileApp;
use Illuminate\Support\Facades\Log;

/**
 * Push do app do celular: o mesmo aviso da central de notificações (texto do NotificationCatalog), só para os tipos que
 * o app lista (MobileApp::NOTIFICATION_TYPES) e para os aparelhos da pessoa com o push permitido. Sai pela fila, depois
 * de gravado o aviso; o número no ícone do app é o de não lidas que o app mostra.
 */
class PushNotifications
{
    public function __construct(protected ApnsClient $apns) {}

    /** Agenda o push do aviso (sem aparelho com push, nada vai para a fila). */
    public static function queue(UserNotification $notification): void
    {
        if (! in_array($notification->type, MobileApp::NOTIFICATION_TYPES, true)) {
            return;
        }
        $devices = UserDevice::where('user_id', $notification->user_id)->where('push_enabled', true)->whereNotNull('push_token');
        if (! $devices->exists()) {
            return;
        }
        SendPushNotification::dispatch($notification->id)->afterCommit();
    }

    /** @return int aparelhos que receberam */
    public function deliver(UserNotification $notification): int
    {
        $user = $notification->user;
        if (! $user || $user->status !== 'active' || $notification->read_at || ! $this->apns->configured()) {
            return 0;
        }
        $text = NotificationCatalog::present($notification);
        $envelopeId = MobileApp::envelopeIdFromUrl($text['url'] ?? null);
        $payload = [
            'aps' => [
                'alert' => array_filter(['title' => $text['title'], 'body' => $text['body'] ?? null]),
                'sound' => 'default',
                'badge' => app(NotificationCenter::class)->summary($user, MobileApp::NOTIFICATION_TYPES)['unread'],
                'thread-id' => $envelopeId ? "envelope-{$envelopeId}" : $notification->type,
            ],
            'notification_id' => $notification->id,
            'type' => $notification->type,
            'envelope_id' => $envelopeId,
        ];
        $sent = 0;
        foreach (UserDevice::where('user_id', $user->id)->where('push_enabled', true)->whereNotNull('push_token')->get() as $device) {
            $result = $this->apns->send((string) $device->push_token, $device->push_environment ?: 'production', $payload, ['apns-collapse-id' => 'n'.$notification->id]);
            if ($result['status'] === 200) {
                $sent++;
                $device->forceFill(['push_failed_at' => null])->saveQuietly();

                continue;
            }
            if (in_array($result['reason'], ApnsClient::DEAD_TOKEN_REASONS, true)) {
                // O app foi apagado ou o token é de outro ambiente: o app manda um novo quando voltar a abrir.
                $device->forceFill(['push_token' => null, 'push_failed_at' => now()])->saveQuietly();
            } else {
                $device->forceFill(['push_failed_at' => now()])->saveQuietly();
                Log::warning('Push da Apple recusado.', ['device' => $device->id, 'status' => $result['status'], 'reason' => $result['reason']]);
            }
        }

        return $sent;
    }
}

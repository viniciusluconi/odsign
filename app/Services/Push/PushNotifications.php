<?php

namespace App\Services\Push;

use App\Jobs\SendPushNotification;
use App\Models\UserDevice;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationCenter;
use App\Support\Brand;
use App\Support\LegalInfo;
use App\Support\MobileApp;
use App\Support\SuperadminModules;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push do app do celular: o mesmo aviso da central de notificações (texto do NotificationCatalog), só para os tipos que
 * o app lista (MobileApp::NOTIFICATION_TYPES) e para os aparelhos da pessoa com o push permitido. Sai pela fila, depois
 * de gravado o aviso; o número no ícone do app é o de não lidas que o app mostra. No iPhone o texto passa pela Apple
 * (APNs): até a Apple valer como suboperadora (LegalInfo::appleSubprocessor, aviso de 30 dias do Acordo de tratamento de
 * dados), vai só o tipo do aviso, sem o assunto do envelope nem os nomes; o app mostra o resto ao abrir. No Android o
 * texto passa pelo Google (Firebase Cloud Messaging), que ainda não está no Acordo: vai sempre só o tipo do aviso.
 */
class PushNotifications
{
    public function __construct(protected ApnsClient $apns, protected FcmClient $fcm) {}

    /** Agenda o push do aviso (sem aparelho com push, nada vai para a fila). */
    public static function queue(UserNotification $notification): void
    {
        $team = self::teamPush($notification);
        if (! $team && ! in_array($notification->type, MobileApp::NOTIFICATION_TYPES, true)) {
            return;
        }
        if ($team && ! SuperadminModules::full($notification->user)) {
            return;
        }
        $devices = UserDevice::where('user_id', $notification->user_id)->where('push_enabled', true)->whereNotNull('push_token')
            ->when($team, fn ($q) => $q->where('platform', '!=', 'android'));
        if (! $devices->exists()) {
            return;
        }
        SendPushNotification::dispatch($notification->id)->afterCommit();
    }

    /** @return int aparelhos que receberam */
    public function deliver(UserNotification $notification): int
    {
        $user = $notification->user;
        if (! $user || $user->status !== 'active' || $notification->read_at) {
            return 0;
        }
        $apple = $this->apns->configured();
        $google = $this->fcm->configured();
        if (! $apple && ! $google) {
            return 0;
        }
        $team = self::teamPush($notification);
        if ($team && ! SuperadminModules::full($user)) {
            return 0;
        }
        $text = NotificationCatalog::present($notification);
        $envelopeId = $team ? null : MobileApp::envelopeIdFromUrl($text['url'] ?? null);
        // Atendimento (só o iPhone do Superadmin completo): abre a conversa ao tocar e agrupa por conversa.
        $conversationId = $team && $notification->subject_type === 'conversation' ? (int) $notification->subject_id : null;
        $badge = app(NotificationCenter::class)->summary($user, MobileApp::NOTIFICATION_TYPES)['unread'];
        $thread = $envelopeId ? "envelope-{$envelopeId}" : ($conversationId ? "support-{$conversationId}" : $notification->type);
        $payload = [
            'aps' => [
                'alert' => self::alert($notification, $text),
                'sound' => 'default',
                'badge' => $badge,
                'thread-id' => $thread,
            ],
            'notification_id' => $notification->id,
            'type' => $notification->type,
            'envelope_id' => $envelopeId,
            'conversation_id' => $conversationId,
        ];
        $sent = 0;
        foreach (UserDevice::where('user_id', $user->id)->where('push_enabled', true)->whereNotNull('push_token')->get() as $device) {
            $android = $device->platform === 'android';
            if ($android ? (! $google || $team) : ! $apple) {
                continue;
            }
            try {
                $result = $android
                    ? $this->fcm->send((string) $device->push_token, self::androidMessage($notification, $envelopeId, $thread, $badge))
                    : $this->apns->send((string) $device->push_token, $device->push_environment ?: 'production', $payload, ['apns-collapse-id' => 'n'.$notification->id]);
            } catch (Throwable $e) {
                // Falha de um aparelho (credencial recusada, rede) não impede os outros nem trava a fila.
                $result = ['status' => 0, 'reason' => 'erro: '.class_basename($e), 'id' => null];
            }
            if ($result['status'] === 200) {
                $sent++;
                $device->forceFill(['push_failed_at' => null])->saveQuietly();

                continue;
            }
            if (in_array($result['reason'], $android ? FcmClient::DEAD_TOKEN_REASONS : ApnsClient::DEAD_TOKEN_REASONS, true)) {
                // O app foi apagado ou o token é de outro ambiente: o app manda um novo quando voltar a abrir.
                $device->forceFill(['push_token' => null, 'push_failed_at' => now()])->saveQuietly();
            } else {
                $device->forceFill(['push_failed_at' => now()])->saveQuietly();
                Log::warning($android ? 'Push do Android recusado.' : 'Push da Apple recusado.', ['device' => $device->id, 'status' => $result['status'], 'reason' => $result['reason']]);
            }
        }

        return $sent;
    }

    /** Aviso da equipe que vai como push para o iPhone do Superadmin completo (MobileApp::SUPERADMIN_PUSH_TYPES). */
    protected static function teamPush(UserNotification $notification): bool
    {
        return in_array($notification->type, MobileApp::SUPERADMIN_PUSH_TYPES, true);
    }

    /**
     * Mensagem do Firebase para o Android: só o tipo do aviso (o Google não está no Acordo de tratamento de dados), os
     * dados que abrem o envelope ao tocar e o agrupamento por envelope. Os valores de `data` são sempre texto.
     *
     * @return array<string, mixed>
     */
    public static function androidMessage(UserNotification $notification, ?string $envelopeId, string $thread, int $badge): array
    {
        $alert = self::neutralAlert($notification);

        return [
            'notification' => $alert,
            'data' => array_filter([
                'notification_id' => (string) $notification->id,
                'type' => $notification->type,
                'envelope_id' => $envelopeId,
                'title' => $alert['title'],
                'body' => $alert['body'],
            ], fn ($value) => $value !== null),
            'android' => [
                'priority' => 'high',
                'collapse_key' => 'n'.$notification->id,
                'notification' => ['channel_id' => 'envelopes', 'tag' => $thread, 'notification_count' => $badge],
            ],
        ];
    }

    /** @return array{title: string, body: string} */
    public static function neutralAlert(UserNotification $notification): array
    {
        return ['title' => NotificationCatalog::definition($notification->type)['label'], 'body' => 'Toque para ver no '.Brand::name().'.'];
    }

    /**
     * Título e texto da notificação no iPhone.
     *
     * @param  array{title: string, body?: ?string}  $text
     * @return array{title: string, body?: string}
     */
    public static function alert(UserNotification $notification, array $text): array
    {
        if (LegalInfo::appleSubprocessor()) {
            return array_filter(['title' => $text['title'], 'body' => $text['body'] ?? null]);
        }

        return self::neutralAlert($notification);
    }
}

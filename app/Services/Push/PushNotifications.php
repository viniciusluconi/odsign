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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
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

    /** Agenda o push do aviso, um trabalho por aparelho: a falha passageira de um se repete só para ele. */
    public static function queue(UserNotification $notification): void
    {
        if (! in_array($notification->type, MobileApp::NOTIFICATION_TYPES, true)) {
            return;
        }
        foreach (self::devices($notification)->pluck('id') as $device) {
            SendPushNotification::dispatch($notification->id, $device)->afterCommit();
        }
    }

    /** @return Builder<UserDevice> os aparelhos da pessoa com o push permitido */
    protected static function devices(UserNotification $notification): Builder
    {
        return UserDevice::where('user_id', $notification->user_id)->where('push_enabled', true)->whereNotNull('push_token');
    }

    /**
     * Manda o push do aviso a um aparelho. falso: não havia o que mandar, ou a Apple ou o Google recusou (fica no log), e
     * outra tentativa daria no mesmo.
     *
     * @throws PushUnavailable falha passageira
     */
    public function deliver(UserNotification $notification, int $deviceId): bool
    {
        $user = $notification->user;
        $device = self::devices($notification)->find($deviceId);
        if (! $user || $user->status !== 'active' || $notification->read_at || ! $device) {
            return false;
        }
        $android = $device->platform === 'android';
        if (! ($android ? $this->fcm : $this->apns)->configured()) {
            return false;
        }
        $text = NotificationCatalog::present($notification);
        $envelopeId = MobileApp::envelopeIdFromUrl($text['url'] ?? null);
        $badge = app(NotificationCenter::class)->summary($user, MobileApp::NOTIFICATION_TYPES)['unread'];
        $thread = $envelopeId ? "envelope-{$envelopeId}" : $notification->type;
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
        ];
        $passing = false;
        try {
            $result = $android
                ? $this->fcm->send((string) $device->push_token, self::androidMessage($notification, $envelopeId, $thread, $badge))
                : $this->apns->send((string) $device->push_token, $device->push_environment ?: 'production', $payload, ['apns-collapse-id' => 'n'.$notification->id]);
            // Token de acesso vencido: o cliente já o descartou, e a próxima tentativa vai com outro.
            $passing = $result['status'] === 429 || $result['status'] >= 500 || $result['reason'] === 'ExpiredProviderToken' || ($android && $result['status'] === 401);
        } catch (ConnectionException|PushUnavailable) {
            $result = ['status' => 0, 'reason' => 'sem resposta'];
            $passing = true;
        } catch (Throwable $e) {
            $result = ['status' => 0, 'reason' => 'erro: '.class_basename($e)]; // a credencial recusada, por exemplo
        }
        if ($result['status'] === 200) {
            $device->forceFill(['push_failed_at' => null])->saveQuietly();

            return true;
        }
        // O app foi apagado ou o token é de outro ambiente: o app manda um novo quando voltar a abrir.
        $gone = in_array($result['reason'], $android ? FcmClient::DEAD_TOKEN_REASONS : ApnsClient::DEAD_TOKEN_REASONS, true);
        $device->forceFill(($gone ? ['push_token' => null] : []) + ['push_failed_at' => now()])->saveQuietly();
        if ($passing) {
            throw new PushUnavailable(($android ? 'Google' : 'Apple').": {$result['reason']} (HTTP {$result['status']})");
        }
        if (! $gone) {
            Log::warning($android ? 'Push do Android recusado.' : 'Push da Apple recusado.', ['device' => $device->id, 'status' => $result['status'], 'reason' => $result['reason']]);
        }

        return false;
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

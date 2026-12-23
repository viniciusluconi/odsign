<?php

namespace App\Services\WhatsApp\Qr;

use App\Jobs\SendWhatsAppQrMessage;
use App\Models\Integration;
use App\Models\Setting;
use App\Models\WhatsappMessage;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * WhatsApp por QR Code (15/12/2026): um número comum, conectado pelo QR Code ao WAHA, envia as mesmas mensagens dos
 * modelos da Cloud API como mensagens comuns. Um método por vez: com a integração `whatsapp_qr` ligada, todos os envios
 * do WhatsApp saem por aqui; desligada, pela Cloud API (a configuração dela fica guardada).
 *
 * As credenciais são lidas na hora (nunca no boot nem do código), também com a integração desligada: o Superadmin
 * conecta o número antes de ligar. A situação conhecida do número (sessão, bloqueio temporário e cota) fica em Setting,
 * atualizada pelo webhook do WAHA e pela conferência agendada (whatsapp:qr-check), nunca por uma chamada no meio de uma
 * tela.
 */
class QrConnection
{
    public const TYPE = 'whatsapp_qr';

    public const STATE_KEY = 'whatsapp_qr.state';

    /** Padrões conservadores (número comum): limite por hora e por dia, e o intervalo mínimo entre avisos, em segundos. */
    public const DEFAULTS = ['api_url' => 'http://waha:3000', 'session' => 'odsign', 'hourly_limit' => 60, 'daily_limit' => 400, 'min_interval' => 20];

    /** Situações da sessão no WAHA e o nome para as telas. */
    public const STATUS_LABELS = [
        'STOPPED' => 'Parada',
        'STARTING' => 'Iniciando',
        'SCAN_QR_CODE' => 'Aguardando a leitura do QR Code',
        'PASSKEY_REQUIRED' => 'Pede a chave de acesso no celular',
        'PASSKEY_CONFIRMATION_REQUIRED' => 'Pede a confirmação no celular',
        'WORKING' => 'Conectado',
        'FAILED' => 'Com falha',
        'MISSING' => 'Não conectado',
        'UNREACHABLE' => 'WAHA fora do ar',
    ];

    /** Sem notícia do 463/475 no fim do bloqueio: pausa padrão, em horas. */
    public const DEFAULT_PAUSE_HOURS = 6;

    protected ?Integration $integration = null;

    protected bool $loaded = false;

    protected function integration(): ?Integration
    {
        if (! $this->loaded) {
            try {
                $this->integration = Integration::where('type', self::TYPE)->first();
            } catch (\Throwable) {
                $this->integration = null;
            }
            $this->loaded = true;
        }

        return $this->integration;
    }

    public function forget(): void
    {
        $this->loaded = false;
        $this->integration = null;
    }

    /** O método QR Code está ligado (no lugar da Cloud API). */
    public function active(): bool
    {
        return (bool) $this->integration()?->active;
    }

    /** @return array{api_url: string, api_key: string, session: string, webhook_secret: string, webhook_url: string, hourly_limit: int, daily_limit: int, min_interval: int} */
    public function settings(): array
    {
        $c = $this->integration()?->credentials ?? [];
        $int = fn (string $k) => max(1, (int) (($c[$k] ?? null) ?: self::DEFAULTS[$k]));

        return [
            'api_url' => rtrim((string) (($c['api_url'] ?? null) ?: self::DEFAULTS['api_url']), '/'),
            'api_key' => (string) ($c['api_key'] ?? ''),
            'session' => (string) (($c['session'] ?? null) ?: self::DEFAULTS['session']),
            'webhook_secret' => (string) ($c['webhook_secret'] ?? ''),
            'webhook_url' => (string) (($c['webhook_url'] ?? null) ?: route('webhooks.whatsapp-qr')),
            'hourly_limit' => $int('hourly_limit'),
            'daily_limit' => $int('daily_limit'),
            'min_interval' => $int('min_interval'),
        ];
    }

    /** Endereço e chave do WAHA informados. */
    public function configured(): bool
    {
        $s = $this->settings();

        return $s['api_url'] !== '' && $s['api_key'] !== '';
    }

    public function client(): WahaClient
    {
        $s = $this->settings();

        return new WahaClient($s['api_url'], $s['api_key'], $s['session']);
    }

    /** Segredo do HMAC do webhook: gerado uma vez e guardado na integração. */
    public function webhookSecret(): string
    {
        $i = $this->integration() ?? Integration::firstOrNew(['type' => self::TYPE]);
        $secret = (string) $i->credential('webhook_secret');
        if ($secret === '') {
            $secret = Str::random(48);
            $i->credentials = ['webhook_secret' => $secret] + ($i->credentials ?? []);
            $i->active ??= false;
            $i->save();
            $this->forget();
        }

        return $secret;
    }

    // ---------------------------------------------------------------- situação conhecida

    /**
     * @return array{status: string, number: string|null, name: string|null, checked_at: string|null, paused_until: string|null, pause_reason: string|null, capping: array<string, mixed>|null, stores: bool|null, error: string|null}
     */
    public function state(): array
    {
        $raw = Setting::get(self::STATE_KEY);
        $s = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);

        return array_merge(['status' => 'MISSING', 'number' => null, 'name' => null, 'checked_at' => null, 'paused_until' => null, 'pause_reason' => null, 'capping' => null, 'stores' => null, 'error' => null], $s);
    }

    /**
     * Junta a mudança ao que está gravado agora, e não ao que este processo leu antes: enquanto a conferência esperava o WAHA, um
     * envio pode ter pausado o número, ou a equipe, retomado.
     *
     * @param  array<string, mixed>  $changes
     */
    public function remember(array $changes): array
    {
        $now = json_decode((string) Setting::query()->whereKey(self::STATE_KEY)->value('value'), true) ?: [];
        $state = array_merge($this->state(), $now, $changes);
        Setting::put(self::STATE_KEY, json_encode($state, JSON_UNESCAPED_UNICODE));

        return $state;
    }

    /**
     * Número pareado (leu o QR Code e não foi desconectado): as ações ficam no ar mesmo com a sessão caída por um tempo,
     * quando os códigos vão pela reserva e os avisos esperam na fila.
     */
    public function paired(): bool
    {
        $s = $this->state();

        return $s['number'] !== null && $s['status'] !== 'MISSING';
    }

    /** Sessão conectada (a última situação conhecida). */
    public function connected(): bool
    {
        return $this->state()['status'] === 'WORKING';
    }

    /** Até quando os envios estão parados pelo bloqueio temporário ou pela cota do número (null: não estão). */
    public function pausedUntil(): ?Carbon
    {
        $until = $this->state()['paused_until'];
        $at = $until ? Carbon::parse($until) : null;

        return $at?->isFuture() ? $at : null;
    }

    /**
     * Para os envios depois de um 463 (bloqueio de contatos novos) ou 475 (cota): lê até quando vale no WAHA e avisa o
     * Superadmin. Nunca reinicia nem pareia de novo, que piora a situação do número.
     */
    public function pause(int $code): void
    {
        $until = null;
        try {
            if ($code === 463) {
                $lock = $this->client()->timelock();
                $until = ! empty($lock['timeEnforcementEnds']) ? Carbon::createFromTimestamp((int) $lock['timeEnforcementEnds']) : null;
            } else {
                $cap = $this->client()->capping();
                $until = ! empty($cap['cycleEnd']) ? Carbon::createFromTimestamp((int) $cap['cycleEnd']) : null;
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsApp por QR Code: não foi possível ler o limite do número', ['error' => $e->getMessage()]);
        }
        $until = $until?->isFuture() ? $until : now()->addHours(self::DEFAULT_PAUSE_HOURS);
        $reason = $code === 463
            ? 'O WhatsApp bloqueou por um tempo o envio deste número para contatos novos (463).'
            : 'O número atingiu a cota de mensagens do WhatsApp (475).';
        $this->remember(['paused_until' => $until->toIso8601String(), 'pause_reason' => $reason]);
        app(PlatformAlerts::class)->whatsappQr($reason.' Os envios pelo QR Code ficam parados até '.Dates::dateTime($until).'; os códigos saem pela reserva.', "pause:{$code}");
    }

    /** Retomar agora (Superadmin): os avisos que dormiam na fila até o fim da pausa também acordam, no ritmo de sempre (QrSender::claimTurn). */
    public function resume(): void
    {
        $this->remember(['paused_until' => null, 'pause_reason' => null]);
        $queue = (array) config('queue.connections.'.config('queue.default'));
        if (($queue['driver'] ?? null) === 'database') {
            $now = now()->getTimestamp();
            DB::connection($queue['connection'] ?? null)->table($queue['table'] ?? 'jobs')->whereNull('reserved_at')->where('available_at', '>', $now)
                ->where('payload', 'like', '%'.class_basename(SendWhatsAppQrMessage::class).'%')->update(['available_at' => $now]);
        }
    }

    /**
     * Relê a sessão no WAHA e guarda (telas do Superadmin, conferência agendada). Só leitura: nunca inicia, reinicia nem
     * pareia. Avisa o Superadmin quando a sessão cai.
     *
     * @return array<string, mixed> a situação guardada
     */
    public function refresh(): array
    {
        $before = $this->state();
        if (! $this->configured()) {
            return $this->remember(['status' => 'MISSING', 'checked_at' => now()->toIso8601String(), 'error' => null]);
        }
        try {
            $info = $this->client()->sessionInfo();
            $changes = ['status' => (string) ($info['status'] ?? 'MISSING'), 'stores' => $info ? WahaClient::storesMessages($info) : null, 'error' => null, 'checked_at' => now()->toIso8601String()];
            if ($me = $info['me'] ?? null) {
                $changes['number'] = preg_replace('/\D+/', '', explode('@', (string) ($me['id'] ?? ''))[0]) ?: null;
                $changes['name'] = $me['pushName'] ?? null;
            }
            if ($changes['status'] === 'WORKING') {
                $cap = $this->client()->capping();
                $changes['capping'] = $cap ? array_intersect_key($cap, array_flip(['cappingStatus', 'totalQuota', 'usedQuota', 'cycleEnd'])) : null;
                $lock = $this->client()->timelock();
                if (! empty($lock['isActive']) && ! empty($lock['timeEnforcementEnds']) && ($end = Carbon::createFromTimestamp((int) $lock['timeEnforcementEnds']))->isFuture()) {
                    $changes['paused_until'] = $end->toIso8601String();
                    $changes['pause_reason'] = 'O WhatsApp bloqueou por um tempo o envio deste número para contatos novos (463).';
                }
            }
        } catch (WahaException $e) {
            $changes = ['status' => 'UNREACHABLE', 'error' => $e->getMessage(), 'checked_at' => now()->toIso8601String()];
        }
        $state = $this->remember($changes);
        $this->watch($before['status'], $state['status']);

        return $state;
    }

    /** message.ack do WAHA => situação da mensagem (ERROR -1, PENDING 0, SERVER 1, DEVICE 2, READ 3, PLAYED 4). */
    public const ACKS = [-1 => 'failed', 1 => 'sent', 2 => 'delivered', 3 => 'read', 4 => 'read'];

    /**
     * Evento do webhook do WAHA (já conferido pelo HMAC): a situação da sessão e a das mensagens que o ODSign enviou.
     * Qualquer outro evento é ignorado sem leitura (o que chega ao número não é lido nem guardado).
     *
     * @param  array<string, mixed>  $event
     */
    public function handleEvent(array $event): void
    {
        $settings = $this->settings();
        if (($event['session'] ?? null) !== $settings['session']) {
            return;
        }
        $payload = (array) ($event['payload'] ?? []);
        if (($event['event'] ?? null) === 'session.status') {
            $before = $this->state()['status'];
            $changes = ['status' => (string) ($payload['status'] ?? 'MISSING'), 'checked_at' => now()->toIso8601String()];
            if (! empty($event['me']['id'])) {
                $changes['number'] = preg_replace('/\D+/', '', explode('@', (string) $event['me']['id'])[0]) ?: null;
                $changes['name'] = $event['me']['pushName'] ?? null;
            }
            $state = $this->remember($changes);
            $this->watch($before, $state['status']);

            return;
        }
        if (($event['event'] ?? null) === 'message.ack' && ($payload['fromMe'] ?? true) && ($status = self::ACKS[(int) ($payload['ack'] ?? 0)] ?? null)) {
            $id = WahaClient::shortId((string) ($payload['id'] ?? ''));
            $message = $id !== '' ? WhatsappMessage::where('provider', 'qr')->where('wamid', $id)->first() : null;
            if (! $message) {
                return;
            }
            if ($status === 'failed') {
                $message->update(['status' => 'failed', 'failed_at' => now(), 'error' => 'O WhatsApp não entregou a mensagem.']);

                return;
            }
            if ((WhatsappMessage::PROGRESS[$status] ?? 0) <= (WhatsappMessage::PROGRESS[$message->status] ?? -1)) {
                return;
            }
            $message->update(['status' => $status] + match ($status) {
                'delivered' => ['delivered_at' => now()],
                'read' => ['delivered_at' => $message->delivered_at ?? now(), 'read_at' => now()],
                default => [],
            });
        }
    }

    /** Sessão que estava conectada e caiu (com a integração ligada): um aviso por queda e dia. */
    public function watch(string $before, string $now): void
    {
        if ($before === 'WORKING' && $now !== 'WORKING' && $this->active()) {
            app(PlatformAlerts::class)->whatsappQr('O número conectado por QR Code saiu de Conectado para "'.(self::STATUS_LABELS[$now] ?? $now).'". Os códigos saem pela reserva e os avisos esperam na fila. Confira o celular e, se preciso, conecte de novo em Superadmin › WhatsApp › Conexão.', 'down:'.$now);
        }
    }
}

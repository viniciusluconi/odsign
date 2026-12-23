<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\Qr\QrSender;
use App\Services\WhatsApp\Qr\WahaException;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Superadmin › WhatsApp › Conexão › QR Code: o endereço e a chave do WAHA, os limites do número, ligar o método (no lugar
 * da Cloud API), conectar o número pelo QR Code ou pelo código de pareamento e desconectar. Conectar e a situação
 * respondem JSON (a janela do QR Code relê a cada poucos segundos); o resto volta para a página.
 */
class WhatsAppQrController extends Controller
{
    public function __construct(protected QrConnection $qr) {}

    /**
     * Situação para as telas.
     *
     * @return array<string, mixed>
     */
    public static function presented(QrConnection $qr): array
    {
        $s = $qr->state();
        $settings = $qr->settings();

        return [
            'active' => $qr->active(),
            'configured' => $qr->configured(),
            'paired' => $qr->paired(),
            'status' => $s['status'],
            'status_label' => QrConnection::STATUS_LABELS[$s['status']] ?? $s['status'],
            'number' => $s['number'] ? Phone::format($s['number']) : null,
            'name' => $s['name'],
            'checked_at' => $s['checked_at'],
            'paused_until' => $qr->pausedUntil()?->toIso8601String(),
            'pause_reason' => $qr->pausedUntil() ? $s['pause_reason'] : null,
            'capping' => $s['capping'],
            'error' => $s['error'],
            'limit_reached' => app(QrSender::class)->overLimit(),
            'settings' => [
                'api_url' => $settings['api_url'],
                'api_key' => Integration::mask($settings['api_key']),
                'session' => $settings['session'],
                'webhook_url' => Integration::where('type', QrConnection::TYPE)->first()?->credential('webhook_url'),
                'hourly_limit' => $settings['hourly_limit'],
                'daily_limit' => $settings['daily_limit'],
                'min_interval' => $settings['min_interval'],
            ],
            'default_webhook_url' => route('webhooks.whatsapp-qr'),
        ];
    }

    /** Configuração e o método em uso (ligar o QR Code só com o número conectado). */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'active' => ['boolean'],
            'api_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'session' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            'webhook_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'hourly_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'daily_limit' => ['nullable', 'integer', 'min:1', 'max:20000'],
            'min_interval' => ['nullable', 'integer', 'min:5', 'max:600'],
        ], ['session.regex' => 'Use letras minúsculas, números, - e _.', 'api_url.url' => 'Informe o endereço completo, com http:// (ex.: http://waha:3000).', 'webhook_url.url' => 'Informe o endereço completo, com https://.'], [
            'api_url' => 'endereço do WAHA', 'api_key' => 'chave da API', 'session' => 'sessão', 'webhook_url' => 'endereço do webhook',
            'hourly_limit' => 'limite por hora', 'daily_limit' => 'limite por dia', 'min_interval' => 'intervalo entre avisos',
        ]);
        $i = Integration::firstOrNew(['type' => QrConnection::TYPE]);
        $c = $i->credentials ?? [];
        foreach (['api_url', 'session', 'webhook_url', 'hourly_limit', 'daily_limit', 'min_interval'] as $f) {
            if ($request->has($f)) {
                $c[$f] = $data[$f] ?? null;
            }
        }
        if ($request->has('api_key') && ! Integration::untouched('api_key', $data['api_key'] ?? null, $c['api_key'] ?? null)) {
            $c['api_key'] = preg_replace('/\s+/u', '', (string) ($data['api_key'] ?? '')) ?: null;
        }
        $c['webhook_secret'] = ($c['webhook_secret'] ?? null) ?: Str::random(48);
        $active = $request->boolean('active', (bool) $i->active);
        // Só liga com a chave do WAHA e o número conectado (sem isso, nada sairia pelo WhatsApp).
        if ($active && ! $i->active && (! filled($c['api_key'] ?? null) || ! $this->qr->paired())) {
            throw ValidationException::withMessages(['active' => 'Conecte o número pelo QR Code antes de usar este método.']);
        }
        $i->replaceCredentials($c);
        $i->active = $active;
        $i->save();
        $this->qr->forget();

        return back()->with('success', match (true) {
            $active && $request->has('active') => 'WhatsApp por QR Code em uso: todas as mensagens do WhatsApp saem pelo número conectado.',
            ! $active && $request->has('active') => 'Cloud API da Meta em uso.',
            default => 'Configuração salva.',
        });
    }

    /** Cria ou inicia a sessão no WAHA (com o webhook assinado) e devolve a situação, com o QR Code quando há. */
    public function start(): JsonResponse
    {
        if (! $this->qr->configured()) {
            return response()->json(['message' => 'Salve o endereço e a chave do WAHA antes de conectar.'], 422);
        }
        try {
            $this->qr->client()->start($this->qr->settings()['webhook_url'], $this->qr->webhookSecret());
        } catch (WahaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->status();
    }

    /** Situação atual (relida no WAHA) e o QR Code enquanto a sessão espera a leitura. */
    public function status(): JsonResponse
    {
        $state = $this->qr->refresh();
        $qr = null;
        if ($state['status'] === 'SCAN_QR_CODE') {
            try {
                $qr = $this->qr->client()->qr();
            } catch (WahaException) {
                $qr = null; // o QR Code troca a cada ~20 s: a próxima leitura traz o novo
            }
        }

        return response()->json(['connection' => self::presented($this->qr), 'qr' => $qr]);
    }

    /** Código de pareamento (no celular: Dispositivos conectados › Conectar com número de telefone). */
    public function code(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', Phone::rule()]], [], ['phone' => 'celular']);
        try {
            $code = $this->qr->client()->requestCode((string) Phone::normalize($data['phone']));
        } catch (WahaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['code' => $code]);
    }

    /** Volta a enviar antes do fim da pausa (quando o Superadmin conferiu no celular que o bloqueio acabou). */
    public function resume(): RedirectResponse
    {
        $this->qr->resume();
        ActivityLog::record('channel_resumed', null, [], 'WhatsApp por QR Code');

        return back()->with('success', 'Envios pelo QR Code retomados.');
    }

    /** Desconecta o número (sai do WhatsApp dele também) e volta para a Cloud API. */
    public function logout(): RedirectResponse
    {
        try {
            if ($this->qr->configured()) {
                $this->qr->client()->logout();
            }
        } catch (WahaException $e) {
            return back()->with('error', $e->getMessage());
        }
        $i = Integration::where('type', QrConnection::TYPE)->first();
        if ($i?->active) {
            $i->update(['active' => false]);
        }
        $this->qr->forget();
        ActivityLog::record('channel_disconnected', null, [], 'WhatsApp por QR Code');
        $this->qr->remember(['status' => 'MISSING', 'number' => null, 'name' => null, 'paused_until' => null, 'pause_reason' => null, 'capping' => null, 'error' => null]);

        return back()->with('success', 'Número desconectado. Os envios voltam para a Cloud API da Meta.');
    }
}

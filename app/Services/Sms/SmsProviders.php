<?php

namespace App\Services\Sms;

use App\Models\Integration;
use App\Models\Setting;
use App\Services\Notifications\PlatformAlerts;
use Illuminate\Support\Facades\Cache;

/**
 * Provedores do SMS da plataforma e a ordem de envio: SMS Mais como principal e Comtele como reserva (ordem e
 * liga/desliga em Superadmin › SMS). As credenciais vêm do painel (integração ativa em Integrações) ou do .env e
 * são lidas na hora: a fila, que roda sem parar, usa na hora o que o Superadmin muda.
 *
 * Pausa: um provedor fora do ar, sem saldo ou com a credencial recusada vai para o fim da ordem por alguns
 * minutos (os próximos SMS saem pela reserva sem esperar o mesmo erro). Ele continua como último recurso e volta
 * com um envio aceito, com o teste da conexão, com o saldo atualizado ou com "Retomar agora".
 */
class SmsProviders
{
    public const PAUSE_SHORT = 120;

    public const PAUSE_LONG = 900;

    /** Provedor => nome, integração (Superadmin › Integrações) e configuração do .env (config/services.php). */
    public const PROVIDERS = [
        'smsmais' => ['label' => SmsMaisClient::NAME, 'integration' => 'smsmais', 'config' => 'services.smsmais'],
        'comtele' => ['label' => 'Comtele', 'integration' => 'sms', 'config' => 'services.sms'],
    ];

    public const DEFAULT_ORDER = ['smsmais', 'comtele'];

    /** @var array<string, Integration|false> */
    protected array $integrations = [];

    /** @var array<string, SmsProvider>|null ordem de envio memorizada (zera ao pausar, retomar ou salvar) */
    protected ?array $route = null;

    public static function label(?string $key): string
    {
        return self::PROVIDERS[$key]['label'] ?? (string) $key;
    }

    /** Provedor de uma integração de Superadmin › Integrações ("sms" é a Comtele). */
    public static function forIntegration(string $type): ?string
    {
        foreach (self::PROVIDERS as $key => $def) {
            if ($def['integration'] === $type) {
                return $key;
            }
        }

        return null;
    }

    /** Ordem de envio (a salva e, no fim, provedores que ainda não estavam nela). @return list<string> */
    public function order(): array
    {
        $saved = json_decode((string) Setting::get('sms.providers.order', ''), true);
        $saved = is_array($saved) ? array_values(array_intersect($saved, array_keys(self::PROVIDERS))) : [];

        return array_values(array_unique([...$saved, ...self::DEFAULT_ORDER]));
    }

    public function enabled(string $key): bool
    {
        return ! in_array($key, $this->disabled(), true);
    }

    /** @return list<string> provedores desligados em Superadmin › SMS */
    public function disabled(): array
    {
        $off = json_decode((string) Setting::get('sms.providers.disabled', ''), true);

        return is_array($off) ? array_values(array_intersect($off, array_keys(self::PROVIDERS))) : [];
    }

    /** @param  list<string>  $order  @param  list<string>  $disabled */
    public function save(array $order, array $disabled): void
    {
        Setting::put('sms.providers.order', json_encode(array_values(array_unique(array_intersect($order, array_keys(self::PROVIDERS))))));
        Setting::put('sms.providers.disabled', json_encode(array_values(array_unique(array_intersect($disabled, array_keys(self::PROVIDERS))))));
        $this->route = null;
    }

    /** Integração salva no painel (ativa ou não), lida uma vez por instância. */
    public function integration(string $key): ?Integration
    {
        if (! array_key_exists($key, $this->integrations)) {
            try {
                $this->integrations[$key] = Integration::where('type', self::PROVIDERS[$key]['integration'])->first() ?? false;
            } catch (\Throwable) {
                $this->integrations[$key] = false; // tabela ainda não migrada
            }
        }

        return $this->integrations[$key] ?: null;
    }

    /** Credenciais em uso: as do painel com a integração ativa; senão, as do .env. @return array<string, mixed> */
    public function credentials(string $key): array
    {
        $i = $this->integration($key);

        return $i?->active ? ($i->credentials ?? []) : (array) config(self::PROVIDERS[$key]['config'], []);
    }

    /** De onde vêm as credenciais: painel, .env ou nenhuma. */
    public function source(string $key): ?string
    {
        if ($this->integration($key)?->active) {
            return 'panel';
        }

        return $this->client($key)->hasKey() ? 'env' : null;
    }

    public function client(string $key, ?array $credentials = null): SmsProvider
    {
        $c = $credentials ?? $this->credentials($key);

        return $key === 'smsmais' ? SmsMaisClient::fromCredentials($c) : ComteleClient::fromCredentials($c);
    }

    /** Algum provedor ligado e pronto para enviar. */
    public function ready(): bool
    {
        return $this->route() !== [];
    }

    /**
     * Provedores ligados e prontos, na ordem de envio; os em pausa vão para o fim (último recurso). Memorizada
     * por instância (uma requisição ou um job): a situação de cada ação consulta a ordem várias vezes.
     *
     * @return array<string, SmsProvider>
     */
    public function route(): array
    {
        if ($this->route !== null) {
            return $this->route;
        }
        $ready = [];
        $paused = [];
        foreach ($this->order() as $key) {
            $client = $this->client($key);
            if (! $this->enabled($key) || ! $client->configured()) {
                continue;
            }
            if ($this->paused($key)) {
                $paused[$key] = $client;
            } else {
                $ready[$key] = $client;
            }
        }

        return $this->route = $ready + $paused;
    }

    /** @return array{until: string, reason: string, status: int|null}|null */
    public function paused(string $key): ?array
    {
        try {
            $p = Cache::get('sms.pause.'.$key);
        } catch (\Throwable) {
            return null;
        }

        return is_array($p) && isset($p['until']) && now()->lt($p['until']) ? $p : null;
    }

    /** @param  int|null  $status  código HTTP que causou a pausa (402: sem saldo) */
    public function pause(string $key, int $seconds, string $reason, ?int $status = null): void
    {
        $this->route = null;
        try {
            Cache::put('sms.pause.'.$key, ['until' => now()->addSeconds($seconds)->toIso8601String(), 'reason' => $reason, 'status' => $status], $seconds);
        } catch (\Throwable) {
            // Sem cache a pausa só deixa de existir: os envios seguem na ordem normal.
        }
        // Sino da equipe (módulo Integrações), no máximo um aviso por hora e provedor.
        app(PlatformAlerts::class)->smsPaused($key, $reason);
    }

    public function resume(string $key): void
    {
        $this->route = null;
        try {
            Cache::forget('sms.pause.'.$key);
        } catch (\Throwable) {
        }
    }

    public function forget(): void
    {
        $this->integrations = [];
        $this->route = null;
    }
}

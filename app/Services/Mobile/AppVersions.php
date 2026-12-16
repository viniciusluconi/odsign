<?php

namespace App\Services\Mobile;

use App\Models\Setting;
use App\Models\UserDevice;
use Illuminate\Http\Request;

/**
 * Versão mínima dos apps do celular, Fase 4 da entrada pelo Firebase (16/12/2026, docs/integracoes/firebase-auth.md):
 * por plataforma, em Superadmin › Configurações › Apps do celular. O app se identifica no User-Agent
 * (`ODSign-iOS/1.4.0 (…)`, `ODSign-Android/1.3.0 (…)`); abaixo da mínima, toda rota do app responde 403 com
 * `code: inactive` (a tela cheia que todas as versões publicadas já mostram) e a mensagem para atualizar. Sem versão
 * mínima, ou sem a versão no User-Agent (modo de demonstração, testes), nada é barrado.
 */
class AppVersions
{
    public const PLATFORMS = ['ios' => 'iOS', 'android' => 'Android'];

    public const STORES = ['ios' => 'na App Store', 'android' => 'no Google Play'];

    /** Aparelhos que contam como em uso: vistos nos últimos dias. */
    public const ACTIVE_DAYS = 30;

    public const VERSION = '/^\d{1,3}(\.\d{1,3}){0,3}$/';

    /** @return array{platform: string, version: string}|null a plataforma e a versão do app, pelo User-Agent */
    public static function fromRequest(Request $request): ?array
    {
        if (! preg_match('#^ODSign-(iOS|Android)/(\d{1,3}(?:\.\d{1,3}){0,3})(?:\s|$)#', (string) $request->userAgent(), $m)) {
            return null;
        }

        return ['platform' => strtolower($m[1]), 'version' => $m[2]];
    }

    public function minimum(string $platform): ?string
    {
        $value = trim((string) Setting::get("apps.min_version.{$platform}"));

        return preg_match(self::VERSION, $value) ? $value : null;
    }

    public function setMinimum(string $platform, ?string $version): void
    {
        Setting::put("apps.min_version.{$platform}", $version !== null && trim($version) !== '' ? trim($version) : null);
    }

    /** O app deste pedido está abaixo da versão mínima? @return array{platform: string, version: string, minimum: string}|null */
    public function outdated(Request $request): ?array
    {
        $app = self::fromRequest($request);
        $minimum = $app ? $this->minimum($app['platform']) : null;
        if (! $app || ! $minimum || version_compare($app['version'], $minimum, '>=')) {
            return null;
        }

        return $app + ['minimum' => $minimum];
    }

    public static function message(string $platform): string
    {
        return 'Esta versão do app ODSign não funciona mais. Atualize o app '.(self::STORES[$platform] ?? 'na loja').' para continuar.';
    }

    /**
     * Versões em uso: aparelhos conectados por plataforma e versão, com quantos foram vistos nos últimos ACTIVE_DAYS dias.
     *
     * @return list<array{platform: string, version: string, devices: int, active: int}>
     */
    public function usage(): array
    {
        $since = now()->subDays(self::ACTIVE_DAYS);
        $rows = UserDevice::query()
            ->selectRaw('platform, app_version, count(*) as devices, sum(case when last_seen_at >= ? then 1 else 0 end) as active', [$since])
            ->groupBy('platform', 'app_version')->get();

        // Os apps gravam a versão com o build ("1.3.1 (130)"): vale só o número; sem número, "?".
        return $rows->map(fn ($r) => [
            'platform' => (string) $r->platform,
            'version' => self::number((string) $r->app_version) ?? '?',
            'devices' => (int) $r->devices,
            'active' => (int) $r->active,
        ])->groupBy(fn ($row) => $row['platform'].'|'.$row['version'])->map(fn ($group) => [
            'platform' => $group->first()['platform'],
            'version' => $group->first()['version'],
            'devices' => $group->sum('devices'),
            'active' => $group->sum('active'),
        ])->sort(fn ($a, $b) => [$a['platform'], self::sortable($b['version'])] <=> [$b['platform'], self::sortable($a['version'])])->values()->all();
    }

    /** Aparelhos em uso de uma plataforma que ficariam barrados com esta versão mínima. */
    public function wouldBlock(string $platform, string $minimum): int
    {
        return collect($this->usage())->where('platform', $platform)
            ->filter(fn ($row) => preg_match(self::VERSION, $row['version']) && version_compare($row['version'], $minimum, '<'))
            ->sum('active');
    }

    /** Aparelhos em uso de uma plataforma que já estão nesta versão ou acima. */
    public function wouldPass(string $platform, string $minimum): int
    {
        return collect($this->usage())->where('platform', $platform)
            ->filter(fn ($row) => preg_match(self::VERSION, $row['version']) && version_compare($row['version'], $minimum, '>='))
            ->sum('active');
    }

    /** O número da versão ("1.3.1" de "1.3.1 (130)"), ou null. */
    public static function number(string $version): ?string
    {
        return preg_match('/^\s*(\d{1,3}(?:\.\d{1,3}){0,3})(?:\s|\(|$)/', $version, $m) ? $m[1] : null;
    }

    protected static function sortable(string $version): string
    {
        return implode('.', array_map(fn ($p) => str_pad($p, 3, '0', STR_PAD_LEFT), explode('.', $version)));
    }
}

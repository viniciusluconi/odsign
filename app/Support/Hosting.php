<?php

namespace App\Support;

/**
 * Onde o app roda (config/hosting.php, docs/hostinger.md): na VPS com o docker compose (padrão) ou na hospedagem
 * compartilhada (HOSTING=shared, Hostinger), sem Docker nem root, com as filas e os agentes pelo cron do agendador.
 */
final class Hosting
{
    public static function shared(): bool
    {
        return config('hosting.mode') === 'shared';
    }

    /**
     * PHP de linha de comando para chamar o artisan e as ferramentas do projeto. HOSTING_PHP_BIN tem prioridade; sem
     * ele, o do processo atual quando ele é o de linha de comando (no servidor web, PHP_BINARY é o lsphp ou o FPM) ou
     * o "php" do PATH.
     */
    public static function php(): string
    {
        $configured = trim((string) config('hosting.php'));
        if ($configured !== '') {
            return $configured;
        }

        return PHP_SAPI === 'cli' && PHP_BINARY !== '' ? PHP_BINARY : 'php';
    }

    /**
     * Binário configurado no .env: caminho absoluto (só se existir e for executável) ou nome procurado no PATH. Null
     * quando não há ou quando a hospedagem desliga o shell_exec (chamar a função derrubaria a requisição no PHP 8).
     */
    public static function binary(?string $configured, string $default): ?string
    {
        $bin = trim((string) $configured) ?: $default;
        if (str_contains($bin, '/')) {
            return is_file($bin) && is_executable($bin) ? $bin : null;
        }
        if (! function_exists('shell_exec')) {
            return null;
        }

        return trim((string) @shell_exec('command -v '.escapeshellarg($bin).' 2>/dev/null')) ?: null;
    }
}

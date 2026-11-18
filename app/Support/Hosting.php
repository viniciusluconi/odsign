<?php

namespace App\Support;

use Symfony\Component\Process\ExecutableFinder;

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
     * O PHP pode iniciar outros programas (Symfony Process, que usa o proc_open)? A Hostinger desliga proc_open, exec,
     * shell_exec e outras no disable_functions por padrão; o app só precisa do proc_open (docs/hostinger.md).
     */
    public static function canSpawn(): bool
    {
        return function_exists('proc_open');
    }

    /**
     * Ambiente das ferramentas do Node (build, vue-tsc, eslint). O rolldown do Vite (Rust) abre uma thread por CPU do
     * servidor (dezenas na Hostinger), e as threads contam no limite de processos da conta (120): a criação falha com
     * EAGAIN e o build aborta com "The global thread pool has not been initialized". Poucas threads bastam.
     * O mesmo vale nos scripts da hospedagem (scripts/hostinger/lib.sh).
     *
     * @return array<string, string>
     */
    public static function nodeEnv(): array
    {
        return ['RAYON_NUM_THREADS' => '4', 'TOKIO_WORKER_THREADS' => '2', 'UV_THREADPOOL_SIZE' => '4'];
    }

    /**
     * Binário configurado no .env: caminho absoluto (só se existir e for executável) ou nome procurado no PATH, em PHP
     * puro (sem shell). Null quando não há.
     */
    public static function binary(?string $configured, string $default): ?string
    {
        $bin = trim((string) $configured) ?: $default;
        if (str_contains($bin, '/')) {
            return is_file($bin) && is_executable($bin) ? $bin : null;
        }

        return (new ExecutableFinder)->find($bin);
    }
}

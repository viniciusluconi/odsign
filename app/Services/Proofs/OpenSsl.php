<?php

namespace App\Services\Proofs;

use Symfony\Component\Process\Process;

/**
 * Chamadas ao binário `openssl` (verificação independente de carimbos RFC 3161, CMS e cadeias X.509).
 * Sem shell: argumentos em lista. Senhas só por variável de ambiente do processo (nunca na linha de comando)
 * e chaves privadas nunca vão para o disco por aqui.
 */
class OpenSsl
{
    public function binary(): string
    {
        return (string) config('proofs.openssl', 'openssl');
    }

    /** @return array{code:int, stdout:string, stderr:string} */
    public function run(array $args, ?string $stdin = null, array $env = [], int $timeout = 30): array
    {
        $process = new Process([$this->binary(), ...$args], null, $env + ['OPENSSL_CONF' => '/dev/null'], $stdin, $timeout);
        $process->run();

        return ['code' => (int) $process->getExitCode(), 'stdout' => $process->getOutput(), 'stderr' => $process->getErrorOutput()];
    }

    /**
     * Executa $fn com um diretório temporário privado (0700), apagado no fim mesmo com erro.
     *
     * @template T
     *
     * @param  callable(string): T  $fn
     * @return T
     */
    public function withTempDir(callable $fn): mixed
    {
        $dir = rtrim(sys_get_temp_dir(), '/').'/odsp-'.bin2hex(random_bytes(8));
        if (! @mkdir($dir, 0700) && ! is_dir($dir)) {
            throw new \RuntimeException('Não foi possível criar o diretório temporário das provas.');
        }
        try {
            return $fn($dir);
        } finally {
            foreach (glob($dir.'/{,.}[!.,!..]*', GLOB_MARK | GLOB_BRACE) ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
    }

    /** Mensagem curta do stderr do openssl (sem caminhos temporários), para registrar como motivo. */
    public static function reason(string $stderr): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $stderr)), fn ($l) => $l !== '' && ! str_starts_with($l, 'Using configuration')));
        $text = implode(' · ', array_slice($lines, 0, 3));

        return mb_substr((string) preg_replace('#/[^\s:]*odsp-[0-9a-f]+/#', '', $text), 0, 300) ?: 'erro desconhecido do OpenSSL';
    }
}

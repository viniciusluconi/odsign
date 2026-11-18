<?php

namespace App\Services\Review;

use App\Support\Hosting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Verificações da revisão de módulo. As de PHP rodam aqui mesmo (container do app); as de frontend
 * precisam do Node do container "vite" e são pedidas ao agente do host (scripts/check-agent.sh,
 * via systemd), que só executa os comandos fixos desta lista: storage/app/review/checks/<id>.req
 * → <id>.out + <id>.status (código de saída, escrito por último). Na hospedagem compartilhada (HOSTING=shared,
 * docs/hostinger.md), o app e o Node da pasta do usuário rodam como o mesmo usuário: as de frontend rodam aqui também.
 */
class CheckRunner
{
    public const CHECKS = [
        'php_tests' => 'Testes automatizados (php artisan test)',
        'pint' => 'Estilo PHP (vendor/bin/pint)',
        'vue_tsc' => 'Tipos do frontend (vue-tsc --noEmit)',
        'eslint' => 'Lint do frontend (eslint resources/js)',
        'build' => 'Build de produção do frontend (vite build)',
    ];

    /** Verificações que dependem do agente do host. */
    public const HOST_CHECKS = ['vue_tsc', 'eslint', 'build'];

    public function __construct(protected ?string $root = null, protected ?string $dir = null, protected int $hostTimeout = 900) {}

    public function dir(string $sub = ''): string
    {
        return ($this->dir ?? storage_path('app/review')).($sub !== '' ? '/'.$sub : '');
    }

    public function hostAgentInstalled(): bool
    {
        if (Hosting::shared()) {
            return $this->node() !== null;
        }

        return is_file($this->dir('checks-agent-installed'));
    }

    /** Node.js da hospedagem compartilhada (HOSTING_NODE_BIN ou o do PATH). */
    public function node(): ?string
    {
        return Hosting::binary(config('hosting.node'), 'node');
    }

    /**
     * @return array{ok: bool, output: string}
     */
    public function run(string $check, ?string $filter = null): array
    {
        return match ($check) {
            'php_tests' => $this->local([Hosting::php(), 'artisan', 'test', ...($filter ? ['--filter='.$filter] : [])], 900),
            'pint' => $this->pint(),
            default => in_array($check, self::HOST_CHECKS, true)
                ? (Hosting::shared() ? $this->frontend($check) : $this->host($check))
                : ['ok' => false, 'output' => "Verificação desconhecida: {$check}. Use: ".implode(', ', array_keys(self::CHECKS))],
        };
    }

    /**
     * Todas as verificações, em ordem (a validação final da revisão).
     *
     * @return array<string, array{ok: bool, output: string}>
     */
    public function all(): array
    {
        $out = [];
        foreach (array_keys(self::CHECKS) as $check) {
            $out[$check] = $this->run($check);
        }

        return $out;
    }

    /** Corrige o estilo e confirma (pint sem --test só reformata; a confirmação é o --test). */
    protected function pint(): array
    {
        $fix = $this->local([Hosting::php(), 'vendor/bin/pint'], 300);
        $test = $this->local([Hosting::php(), 'vendor/bin/pint', '--test'], 300);

        return ['ok' => $test['ok'], 'output' => trim($fix['output']."\n".$test['output'])];
    }

    /**
     * Ambiente limpo: sem as variáveis do .env carregadas neste processo, que teriam precedência sobre
     * o phpunit.xml e fariam os testes usarem o banco real.
     *
     * @param  string[]  $cmd
     */
    protected function local(array $cmd, int $timeout, ?string $pathPrefix = null): array
    {
        $path = getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin';
        $res = Process::path($this->root ?? base_path())->timeout($timeout)
            ->run(['env', '-i', 'PATH='.($pathPrefix ? $pathPrefix.':' : '').$path, 'HOME=/tmp', 'LC_ALL=C.UTF-8',
                ...array_map(fn ($k, $v) => "{$k}={$v}", array_keys(Hosting::nodeEnv()), Hosting::nodeEnv()), ...$cmd]);

        return ['ok' => $res->successful(), 'output' => $this->tail($res->output()."\n".$res->errorOutput())];
    }

    /**
     * Verificações de frontend na hospedagem compartilhada: os mesmos comandos fixos do scripts/check-agent.sh, com o
     * Node da pasta do usuário à frente do PATH (npx do mesmo Node). Sem node_modules, instala antes (npm ci).
     */
    protected function frontend(string $check): array
    {
        $node = $this->node();
        if (! $node) {
            return ['ok' => false, 'output' => 'Node.js não encontrado na hospedagem (HOSTING_NODE_BIN, docs/hostinger.md).'];
        }
        $bin = dirname($node);
        $root = $this->root ?? base_path();
        if (! is_dir($root.'/node_modules')) {
            $install = $this->local(['npm', 'ci', '--no-audit', '--no-fund'], 900, $bin);
            if (! $install['ok']) {
                return ['ok' => false, 'output' => "npm ci falhou:\n".$install['output']];
            }
        }

        return match ($check) {
            'vue_tsc' => $this->local(['npx', 'vue-tsc', '--noEmit'], 600, $bin),
            'eslint' => $this->local(['npx', 'eslint', 'resources/js'], 600, $bin),
            default => $this->local(['npx', 'vite', 'build', '--outDir', rtrim(sys_get_temp_dir(), '/').'/odsign-build-check', '--emptyOutDir'], 600, $bin),
        };
    }

    protected function host(string $check): array
    {
        if (! $this->hostAgentInstalled()) {
            return ['ok' => false, 'output' => 'Agente de verificações do host não instalado (scripts/install-check-agent.sh).'];
        }
        $id = Str::lower((string) Str::ulid());
        $base = $this->dir("checks/{$id}");
        File::ensureDirectoryExists($this->dir('checks'));
        File::put($base.'.req', $check."\n");

        $deadline = time() + $this->hostTimeout;
        while (time() < $deadline) {
            if (is_file($base.'.status')) {
                $code = (int) trim((string) file_get_contents($base.'.status'));
                $output = (string) @file_get_contents($base.'.out');
                File::delete([$base.'.status', $base.'.out', $base.'.req']);

                return ['ok' => $code === 0, 'output' => $this->tail($output)];
            }
            usleep(500_000);
        }
        File::delete($base.'.req');

        return ['ok' => false, 'output' => "O agente do host não respondeu em {$this->hostTimeout}s (verifique: systemctl status odsign-checks.path)."];
    }

    protected function tail(string $s, int $max = 12_000): string
    {
        $s = trim(preg_replace('/\e\[[\d;]*m/', '', $s) ?? $s);

        return mb_strlen($s) > $max ? '… (início omitido)'."\n".mb_substr($s, -$max) : $s;
    }
}

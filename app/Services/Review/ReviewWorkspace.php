<?php

namespace App\Services\Review;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Acesso da IA ao código local durante a revisão de módulo: leitura, busca e edição de arquivos,
 * sempre dentro do projeto e fora das áreas protegidas. Guarda o conteúdo original de cada arquivo
 * alterado (storage/app/reviews/<id>/original) para listar e comparar as alterações da revisão.
 */
class ReviewWorkspace
{
    /** Nunca lidos nem alterados (segredos, dependências, artefatos gerados, histórico git). */
    public const HIDDEN = ['.env', '.git/', 'vendor/', 'node_modules/', 'storage/', 'public/build/', 'public/hot', 'public/storage', 'bootstrap/cache/', 'auth.json'];

    /**
     * Podem ser lidos, mas não alterados: scripts que rodam no host como root, infraestrutura,
     * dependências travadas e o próprio mecanismo de revisão.
     */
    public const READ_ONLY = ['scripts/', 'docker/', 'docker-compose', 'Dockerfile', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'app/Services/Review/', 'app/Console/Commands/RunModuleReview.php', 'app/Console/Commands/ReviewMcp.php', 'app/Services/Ai/ClaudeCodeCli.php', '.github/', 'database/database.sqlite', 'VERSION', 'CHANGELOG.md'];

    public const MAX_READ_LINES = 2000;

    public const MAX_OUTPUT = 30_000;

    /** @var array<string, string|null> caminho => conteúdo original (null = arquivo criado na revisão) */
    protected array $originals = [];

    public function __construct(protected string $root, protected string $stateDir)
    {
        $this->root = rtrim($root, '/');
        $this->reload();
    }

    /** Relê o estado gravado (na revisão pela assinatura quem edita é o servidor MCP, outro processo). */
    public function reload(): void
    {
        $this->originals = is_file($this->stateDir.'/originals.json')
            ? (json_decode((string) file_get_contents($this->stateDir.'/originals.json'), true) ?: [])
            : [];
    }

    public function root(): string
    {
        return $this->root;
    }

    /** Caminho relativo normalizado e validado (sem "..", dentro do projeto, fora das áreas ocultas). */
    public function normalize(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if (str_starts_with($path, $this->root.'/')) {
            $path = substr($path, strlen($this->root) + 1);
        }
        $path = ltrim($path, '/');
        if (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }
        $parts = [];
        foreach (explode('/', $path) as $p) {
            if ($p === '' || $p === '.') {
                continue;
            }
            if ($p === '..') {
                throw new RuntimeException("Caminho fora do projeto: {$path}");
            }
            $parts[] = $p;
        }
        $rel = implode('/', $parts);
        if ($this->matches($rel, self::HIDDEN)) {
            throw new RuntimeException("Caminho protegido (não acessível na revisão): {$rel}");
        }
        $real = realpath($this->root.'/'.$rel);
        if ($real !== false && $real !== $this->root && ! str_starts_with($real, $this->root.'/')) {
            throw new RuntimeException("Caminho fora do projeto: {$rel}");
        }

        return $rel;
    }

    public function isReadOnly(string $rel): bool
    {
        return $this->matches($rel, self::READ_ONLY);
    }

    /** @param  string[]  $prefixes */
    protected function matches(string $rel, array $prefixes): bool
    {
        foreach ($prefixes as $p) {
            if ($rel === rtrim($p, '/') || str_starts_with($rel, $p)) {
                return true;
            }
        }

        return false;
    }

    public function listFiles(string $path = '', ?string $pattern = null): string
    {
        $rel = $path === '' ? '' : $this->normalize($path);
        $res = $this->git(['ls-files', '--cached', '--others', '--exclude-standard', '--', $rel === '' ? '.' : $rel]);
        $files = array_values(array_filter(explode("\n", trim($res)), function ($f) use ($pattern) {
            if ($f === '' || $this->matches($f, self::HIDDEN)) {
                return false;
            }

            return ! $pattern || fnmatch($pattern, $f) || fnmatch($pattern, basename($f));
        }));
        if (! $files) {
            return 'Nenhum arquivo encontrado.';
        }
        $total = count($files);
        $files = array_slice($files, 0, 500);

        return implode("\n", $files).($total > 500 ? "\n… (".($total - 500).' arquivos omitidos; refine o caminho ou o padrão)' : '');
    }

    public function read(string $path, int $offset = 1, ?int $limit = null): string
    {
        $rel = $this->normalize($path);
        $file = $this->root.'/'.$rel;
        if (! is_file($file)) {
            throw new RuntimeException("Arquivo não encontrado: {$rel}");
        }
        $lines = explode("\n", (string) file_get_contents($file));
        $offset = max(1, $offset);
        $limit = min(self::MAX_READ_LINES, max(1, $limit ?? self::MAX_READ_LINES));
        $slice = array_slice($lines, $offset - 1, $limit, true);
        $out = [];
        foreach ($slice as $i => $line) {
            $out[] = ($i + 1)."\t".mb_strimwidth($line, 0, 2000, '…');
        }
        $rest = count($lines) - ($offset - 1 + count($slice));

        return ($out ? implode("\n", $out) : '(arquivo vazio ou intervalo fora do arquivo)').($rest > 0 ? "\n… ({$rest} linhas restantes; use offset)" : '');
    }

    public function search(string $pattern, string $path = '', ?string $glob = null): string
    {
        $rel = $path === '' ? '.' : $this->normalize($path);
        $spec = $glob ? ':(glob)'.($rel === '.' ? '' : rtrim($rel, '/').'/').'**/'.$glob : $rel;
        $out = $this->git(['grep', '-n', '-I', '-E', '--untracked', '-e', $pattern, '--', $spec], allowFail: true);
        $lines = array_values(array_filter(explode("\n", trim($out)), fn ($l) => $l !== '' && ! $this->matches(explode(':', $l, 2)[0], self::HIDDEN)));
        if (! $lines) {
            return 'Nenhuma ocorrência.';
        }
        $total = count($lines);

        return $this->clip(implode("\n", array_map(fn ($l) => mb_strimwidth($l, 0, 400, '…'), array_slice($lines, 0, 300)))
            .($total > 300 ? "\n… (".($total - 300).' ocorrências omitidas)' : ''));
    }

    public function write(string $path, string $content): string
    {
        $rel = $this->writable($path);
        $file = $this->root.'/'.$rel;
        $this->remember($rel);
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $content);

        return "Arquivo gravado: {$rel} (".substr_count($content, "\n").' linhas).';
    }

    public function edit(string $path, string $old, string $new, bool $all = false): string
    {
        $rel = $this->writable($path);
        $file = $this->root.'/'.$rel;
        if (! is_file($file)) {
            throw new RuntimeException("Arquivo não encontrado: {$rel}");
        }
        if ($old === '') {
            throw new RuntimeException('old_string vazio; use write_file para criar arquivos.');
        }
        $content = (string) file_get_contents($file);
        $count = substr_count($content, $old);
        if ($count === 0) {
            throw new RuntimeException('old_string não encontrado no arquivo (confira espaços e quebras de linha; leia o arquivo de novo).');
        }
        if ($count > 1 && ! $all) {
            throw new RuntimeException("old_string aparece {$count} vezes; inclua mais contexto ou use replace_all.");
        }
        $this->remember($rel);
        File::put($file, $all ? str_replace($old, $new, $content) : preg_replace('/'.preg_quote($old, '/').'/', addcslashes($new, '\\$'), $content, 1));

        return "Arquivo editado: {$rel} ({$count} ocorrência(s)).";
    }

    public function delete(string $path): string
    {
        $rel = $this->writable($path);
        if (! is_file($this->root.'/'.$rel)) {
            throw new RuntimeException("Arquivo não encontrado: {$rel}");
        }
        $this->remember($rel);
        File::delete($this->root.'/'.$rel);

        return "Arquivo removido: {$rel}";
    }

    /** Diff (unificado) das alterações feitas nesta revisão; com $path, só daquele arquivo. */
    public function diff(?string $path = null): string
    {
        $paths = $path ? [$this->normalize($path)] : array_keys($this->originals);
        $out = [];
        foreach ($paths as $rel) {
            if (! array_key_exists($rel, $this->originals)) {
                $out[] = "{$rel}: sem alterações nesta revisão.";

                continue;
            }
            $a = $this->stateDir.'/diff-a';
            $b = $this->stateDir.'/diff-b';
            File::put($a, (string) $this->originals[$rel]);
            File::put($b, is_file($this->root.'/'.$rel) ? (string) file_get_contents($this->root.'/'.$rel) : '');
            $res = Process::timeout(30)->run(['git', 'diff', '--no-index', '--no-color', '-U3', '--', $a, $b]);
            $d = preg_replace(['#a?'.preg_quote($a, '#').'#', '#b?'.preg_quote($b, '#').'#'], ["a/{$rel}", "b/{$rel}"], $res->output());
            $out[] = trim((string) $d) !== '' ? trim((string) $d) : "{$rel}: igual ao original.";
            File::delete([$a, $b]);
        }

        return $out ? $this->clip(implode("\n\n", $out)) : 'Nenhum arquivo alterado nesta revisão ainda.';
    }

    /** @return list<string> arquivos alterados nesta revisão (que ficaram diferentes do original) */
    public function changedFiles(): array
    {
        return array_values(array_filter(array_keys($this->originals), function ($rel) {
            $now = is_file($this->root.'/'.$rel) ? (string) file_get_contents($this->root.'/'.$rel) : null;

            return $now !== $this->originals[$rel];
        }));
    }

    protected function writable(string $path): string
    {
        $rel = $this->normalize($path);
        if ($rel === '' || $this->isReadOnly($rel)) {
            throw new RuntimeException("Arquivo somente leitura na revisão: {$rel}. Descreva no relatório a alteração necessária.");
        }

        return $rel;
    }

    protected function remember(string $rel): void
    {
        if (array_key_exists($rel, $this->originals)) {
            return;
        }
        $file = $this->root.'/'.$rel;
        $this->originals[$rel] = is_file($file) ? (string) file_get_contents($file) : null;
        File::ensureDirectoryExists($this->stateDir);
        File::put($this->stateDir.'/originals.json', json_encode($this->originals));
    }

    /** @param  string[]  $args */
    protected function git(array $args, bool $allowFail = false): string
    {
        $res = Process::path($this->root)->timeout(60)->env(['LC_ALL' => 'C', 'GIT_TERMINAL_PROMPT' => '0'])
            ->run(['git', '-c', 'safe.directory=*', '-c', 'core.quotePath=false', ...$args]);
        if (! $res->successful() && ! $allowFail) {
            throw new RuntimeException('git: '.trim($res->errorOutput() ?: $res->output()));
        }

        return $res->output();
    }

    public function clip(string $s): string
    {
        return mb_strlen($s) > self::MAX_OUTPUT ? mb_substr($s, 0, self::MAX_OUTPUT)."\n… (saída cortada)" : $s;
    }
}

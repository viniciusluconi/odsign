<?php

namespace App\Services\Git;

use App\Models\Integration;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Operações git no código do aplicativo (o diretório do projeto montado no container). O acesso ao GitHub
 * usa o token da integração "github" (ou GITHUB_TOKEN), enviado só no cabeçalho da requisição — nunca gravado no .git
 * nem na linha de comando (vai pelo ambiente do processo, em GIT_CONFIG_*).
 */
class GitRepository
{
    /** Status de `git status --porcelain` que indicam arquivo em conflito (não mesclado). */
    public const UNMERGED = ['DD', 'AU', 'UD', 'UA', 'DU', 'AA', 'UU'];

    /**
     * Único endereço que recebe o token: o cabeçalho vai com escopo de URL (http.<url>.extraHeader), então um origin
     * apontando para outro host (ou um redirecionamento) nunca o recebe.
     */
    public const AUTH_URL = 'https://github.com/';

    public function __construct(protected ?string $path = null, protected ?string $token = null) {}

    public static function fromIntegration(): self
    {
        return new self(null, Integration::active('github')?->credential('token') ?: config('services.github.token'));
    }

    /** Mesmo repositório com outro token (teste das credenciais salvas em Integrações › GitHub). */
    public function withToken(?string $token): self
    {
        return new self($this->path, $token);
    }

    public function path(): string
    {
        return $this->path ?? base_path();
    }

    public function hasToken(): bool
    {
        return (bool) $this->token;
    }

    public function isRepo(): bool
    {
        return is_dir($this->path().'/.git') && $this->run(['rev-parse', '--is-inside-work-tree'], check: false)->successful();
    }

    /**
     * @param  string[]  $args
     */
    public function run(array $args, bool $auth = false, int $timeout = 60, bool $check = true): ProcessResult
    {
        // Manutenção automática (git >= 2.47, depois de fetch, commit e merge) sem --detach: o processo destacado
        // fica órfão e, sem um init que o recolha, vira zumbi até esgotar o limite de processos do container.
        $base = ['git', '-c', 'safe.directory=*', '-c', 'core.quotePath=false', '-c', 'credential.helper=', '-c', 'maintenance.autoDetach=false', '-c', 'gc.autoDetach=false'];
        // Caminhos sempre literais: um arquivo chamado "*.txt" ou ":(exclude)x" não vira padrão de pathspec.
        $env = ['GIT_TERMINAL_PROMPT' => '0', 'LC_ALL' => 'C', 'GIT_LITERAL_PATHSPECS' => '1'];
        if ($auth && $this->token) {
            // Pelo ambiente (git >= 2.31), não por "-c": a linha de comando aparece no `ps` e na mensagem de tempo limite.
            $env += ['GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.'.self::AUTH_URL.'.extraHeader', 'GIT_CONFIG_VALUE_0' => 'Authorization: Basic '.base64_encode('x-access-token:'.$this->token)];
        }
        try {
            $res = Process::path($this->path())->timeout($timeout)->env($env)->run([...$base, ...$args]);
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('git '.$this->command($args).": tempo limite de {$timeout} s esgotado (sem resposta do GitHub).");
        }
        if ($check && ! $res->successful()) {
            $out = $res->errorOutput() ?: $res->output();
            // Token sem acesso a este repositório (o GitHub responde 403 "Write access to repository not granted" até
            // no fetch quando o token fino não inclui o repositório ou não tem Contents).
            if ($auth && $this->token && preg_match('/not granted|error: 403|returned error: 403/i', $out)) {
                $repo = preg_replace('#^https://github\.com/|\.git$#', '', (string) $this->remoteUrl());
                throw new RuntimeException('git '.$this->command($args).": o token do GitHub não tem acesso ao repositório {$repo}. Inclua o repositório no token, com permissão Contents de leitura, e salve-o em Integrações › GitHub.");
            }
            throw new RuntimeException('git '.$this->command($args).': '.$this->clean($out));
        }

        return $res;
    }

    /** Subcomando git (ignora as opções "-c chave=valor" antes dele) para as mensagens de erro. */
    protected function command(array $args): string
    {
        for ($i = 0; $i < count($args); $i++) {
            if ($args[$i] === '-c') {
                $i++;

                continue;
            }

            return (string) $args[$i];
        }

        return '';
    }

    public function out(array $args, bool $auth = false, int $timeout = 60): string
    {
        return trim($this->run($args, $auth, $timeout)->output());
    }

    /**
     * Nome exato do branch atual ("HEAD" quando destacado). Não usa `rev-parse --abbrev-ref`, que devolve "heads/main"
     * quando existe uma tag "main" (o push criaria refs/heads/heads/main no GitHub) e falha num branch ainda sem commits.
     */
    public function branch(): string
    {
        $ref = trim($this->run(['symbolic-ref', '--quiet', 'HEAD'], check: false)->output());

        return str_starts_with($ref, 'refs/heads/') ? substr($ref, strlen('refs/heads/')) : 'HEAD';
    }

    public function remoteUrl(): ?string
    {
        $url = trim($this->run(['remote', 'get-url', 'origin'], check: false)->output());

        return $url !== '' ? self::stripUrlCredentials($url) : null;
    }

    /** O origin é do GitHub por HTTPS (o único endereço para onde o token vai, AUTH_URL). */
    public function remoteIsGitHub(): bool
    {
        return str_starts_with(strtolower((string) $this->remoteUrl()), self::AUTH_URL);
    }

    /** Remove usuário/senha/token embutidos em URLs (https://user:token@host/...). */
    public static function stripUrlCredentials(string $text): string
    {
        return (string) preg_replace('#([a-z][a-z0-9+.-]*://)[^/@\s]+@#i', '$1', $text);
    }

    /** Arquivos em conflito (merge, rebase, stash pop) ainda não resolvidos. */
    public function conflicts(): array
    {
        return array_values(array_map(fn ($f) => $f['path'], array_filter($this->pending(), fn ($f) => in_array($f['status'], self::UNMERGED, true))));
    }

    /** Operação git interrompida (merge, rebase, cherry-pick, revert) ou null. */
    public function operationInProgress(): ?string
    {
        $dir = $this->out(['rev-parse', '--absolute-git-dir']);
        foreach (['MERGE_HEAD' => 'merge', 'rebase-merge' => 'rebase', 'rebase-apply' => 'rebase', 'CHERRY_PICK_HEAD' => 'cherry-pick', 'REVERT_HEAD' => 'revert'] as $file => $op) {
            if (file_exists("{$dir}/{$file}")) {
                return $op;
            }
        }

        return null;
    }

    /** Nome de branch utilizável em refs/heads (sem HEAD destacado nem nomes inválidos). */
    public function validBranch(string $branch): bool
    {
        return $branch !== '' && $branch !== 'HEAD' && ! str_starts_with($branch, '-')
            && $this->run(['check-ref-format', "refs/heads/{$branch}"], check: false)->successful();
    }

    /**
     * Impedimento estrutural para commit/sincronização (sem origin, HEAD destacado, operação ou conflito pendente), ou null.
     */
    public function problem(): ?string
    {
        if (! $this->remoteUrl()) {
            return 'O repositório não tem remote "origin". Configure no servidor o remote do GitHub (git remote add origin ...) para sincronizar.';
        }
        if (! $this->validBranch($this->branch())) {
            return 'O repositório não está em um branch (HEAD destacado ou nome inválido). Faça checkout do branch no servidor antes de sincronizar.';
        }
        if (! $this->run(['rev-parse', '--verify', '--quiet', 'HEAD'], check: false)->successful()) {
            return 'O repositório ainda não tem nenhum commit. Faça o primeiro commit no servidor antes de sincronizar.';
        }

        return $this->localProblem();
    }

    /** Operação interrompida ou arquivos em conflito: nada é commitado nem integrado até resolver no servidor. */
    public function localProblem(): ?string
    {
        if ($op = $this->operationInProgress()) {
            return "Há um {$op} em andamento no repositório. Conclua ou aborte no servidor (git {$op} --continue ou --abort) antes de continuar.";
        }
        if ($conflicts = $this->conflicts()) {
            return 'Há '.count($conflicts).' arquivo(s) em conflito ('.Str::limit(implode(', ', $conflicts), 200).'). Resolva no servidor antes de continuar.';
        }

        return null;
    }

    /**
     * Alterações não commitadas (inclui arquivos novos).
     *
     * @return list<array{status: string, path: string, from: string|null}>
     */
    public function pending(): array
    {
        $raw = $this->run(['status', '--porcelain=v1', '-z', '--untracked-files=all'])->output();
        $parts = explode("\0", rtrim($raw, "\0"));
        $files = [];
        for ($i = 0; $i < count($parts); $i++) {
            $entry = $parts[$i];
            if (strlen($entry) < 4) {
                continue;
            }
            $status = substr($entry, 0, 2);
            $from = null;
            if ($status[0] === 'R' || $status[0] === 'C') {
                $from = $parts[++$i] ?? null;
            }
            $files[] = ['status' => trim($status) ?: $status, 'path' => substr($entry, 3), 'from' => $from];
        }

        return $files;
    }

    public function fetch(): void
    {
        $this->run(['fetch', '--quiet', '--prune', 'origin'], auth: true, timeout: 120);
    }

    /** @return array{ahead: int, behind: int, remote: bool} */
    public function aheadBehind(): array
    {
        $branch = $this->branch();
        // HEAD destacado não tem branch correspondente no GitHub (refs/remotes/origin/HEAD é só um apontador).
        $remote = $branch !== 'HEAD' && $this->run(['rev-parse', '--verify', '--quiet', "refs/remotes/origin/{$branch}"], check: false)->successful();
        if (! $remote) {
            return ['ahead' => (int) $this->out(['rev-list', '--count', 'HEAD']), 'behind' => 0, 'remote' => false];
        }
        [$ahead, $behind] = array_map('intval', preg_split('/\s+/', $this->out(['rev-list', '--left-right', '--count', "HEAD...refs/remotes/origin/{$branch}"])));

        return ['ahead' => $ahead, 'behind' => $behind, 'remote' => true];
    }

    /**
     * Situação para o modal de troca de versão.
     *
     * @return array<string, mixed>
     */
    public function status(bool $fetch = true): array
    {
        if (! $this->isRepo()) {
            return ['repo' => false, 'error' => 'O diretório do aplicativo não é um repositório git.'];
        }
        $error = null;
        try {
            $error = $this->problem();
            if (! $error && $fetch) {
                try {
                    $this->fetch();
                } catch (\Throwable $e) {
                    $error = ! $this->hasToken() && preg_match('/Username|Authentication|could not read|403|401/i', $e->getMessage())
                        ? 'O GitHub pediu autenticação. Configure o token em Integrações › GitHub.'
                        : 'Não foi possível consultar o GitHub: '.$this->clean($e->getMessage());
                }
            }
            $pending = $this->pending();
            $ab = $this->aheadBehind();
            $head = $this->out(['log', '-1', '--pretty=format:%h %s']);
        } catch (\Throwable $e) {
            // Repositório que não dá para ler (sem commits, git falhando): a situação mostra o motivo e a troca de versão
            // fica bloqueada, em vez de um erro 500 no modal.
            return ['repo' => false, 'error' => $error ?: 'Não foi possível ler o repositório: '.$this->clean($e->getMessage()), 'token' => $this->hasToken()];
        }

        return [
            'repo' => true,
            'branch' => $this->branch(),
            'remote_url' => $this->remoteUrl(),
            'head' => $head,
            'pending' => count($pending),
            'files' => array_slice(array_map(fn ($f) => $f['status'].' '.$f['path'], $pending), 0, 50),
            ...$ab,
            'fetched' => $fetch && ! $error,
            // Hora da consulta ao GitHub (o "atrás do GitHub" vale a partir dela).
            'checked_at' => $fetch && ! $error ? now()->toIso8601String() : null,
            'error' => $error,
            'token' => $this->hasToken(),
        ];
    }

    /**
     * O que entrou no código depois da versão no ar: as mensagens dos commits (sem os de merge) e os arquivos mudados. O
     * ponto de partida é o commit que gravou a versão no arquivo VERSION. Na troca pelo painel, o agente muda o VERSION
     * depois do deploy e ele entra no commit seguinte, que já é trabalho novo ($bumpIsNew); na publicação à mão, o commit
     * da versão é ela mesma. A versão ainda sem commit não tem nada depois dela.
     *
     * @return array{commits: list<string>, files: list<string>}
     */
    public function sinceVersion(string $version, bool $bumpIsNew, int $max): array
    {
        $bump = $this->out(['log', '-1', '--first-parent', '--format=%H', '--', 'VERSION']);
        if ($bump === '' || $this->out(['show', 'HEAD:VERSION']) !== $version) {
            return ['commits' => [], 'files' => []];
        }
        $from = $bumpIsNew ? $this->out(['rev-parse', "{$bump}^"]) : $bump;
        $log = $this->out(['log', '--no-merges', "--max-count={$max}", '--format=%B%x00', "{$from}..HEAD"]);

        return [
            'commits' => array_values(array_filter(array_map('trim', explode("\0", $log)))),
            'files' => array_values(array_filter(explode("\n", $this->out(['diff', '--name-only', $from, 'HEAD'])))),
        ];
    }

    /** Motivo que impede a troca de versão, ou null quando tudo foi commitado e enviado ao GitHub. */
    public function releaseBlocker(): ?string
    {
        $s = $this->status();
        if (! $s['repo']) {
            return $s['error'];
        }
        if ($s['error']) {
            return $s['error'];
        }
        if ($s['pending'] > 0) {
            return "Há {$s['pending']} alteração(ões) sem commit. Faça o commit no servidor antes de alterar a versão.";
        }
        if ($s['behind'] > 0 || $s['ahead'] > 0 || ! $s['remote']) {
            return 'O código local não está sincronizado com o GitHub. Faça o push no servidor antes de alterar a versão.';
        }

        return null;
    }

    /** Remove o token de mensagens de erro e limita o tamanho. */
    public function clean(string $message): string
    {
        if ($this->token) {
            $message = str_replace([$this->token, base64_encode('x-access-token:'.$this->token)], '••••', $message);
        }

        return Str::limit(trim(self::stripUrlCredentials($message)), 400);
    }
}

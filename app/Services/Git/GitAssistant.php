<?php

namespace App\Services\Git;

use App\Models\User;
use App\Services\Ai\AiProvider;
use App\Support\Hosting;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Commit e sincronização com o GitHub conduzidos pela IA (a conexão de Revisões de IA › Configurações, AiRouting::operator):
 * - commit(): agrupa as alterações pendentes em um ou mais commits com mensagens adequadas;
 * - sync(): busca o GitHub, integra o que estiver no remoto (merge, sem reescrever histórico), resolve
 *   conflitos arquivo a arquivo com a IA e faz push. Nunca usa force push; em qualquer falha o merge é abortado.
 */
class GitAssistant
{
    /** Contexto máximo enviado para planejar os commits (caracteres). */
    public const CONTEXT_LIMIT = 150_000;

    public const FILE_DIFF_LIMIT = 4_000;

    /** Arquivo em conflito maior que isso não é resolvido pela IA. */
    public const CONFLICT_FILE_LIMIT = 200_000;

    /** Conteúdo que não sai do servidor (só o nome do arquivo vai para a IA). */
    public const PRIVATE_PATHS = ['.env'];

    public function __construct(protected GitRepository $git, protected AiProvider $ai) {}

    /**
     * @return array{commits: list<array{sha: string, message: string, files: int}>}
     */
    public function commit(User $user): array
    {
        $pending = $this->git->pending();
        if (! $pending) {
            throw new RuntimeException('Não há alterações pendentes para commitar.');
        }
        // Com merge/rebase interrompido ou conflito, o "reset" abaixo desfaria o estado da operação e os marcadores
        // de conflito seriam commitados; em HEAD destacado os commits ficariam fora de qualquer branch.
        if ($problem = $this->git->localProblem()) {
            throw new RuntimeException($problem);
        }
        if (! $this->git->validBranch($this->git->branch())) {
            throw new RuntimeException('O repositório não está em um branch (HEAD destacado). Faça checkout do branch no servidor antes de commitar.');
        }
        // Arquivo de ambiente fora do .gitignore (.env.local, .env.staging...) iria com as credenciais para o GitHub.
        $env = array_values(array_filter(array_column($pending, 'path'), fn ($p) => self::isEnvFile($p)));
        if ($env) {
            throw new RuntimeException('Arquivo(s) de ambiente com credenciais não entram em commit: '.implode(', ', array_slice($env, 0, 5)).'. Inclua no .gitignore ou remova do diretório no servidor.');
        }
        if (! $this->ai->configured()) {
            throw new RuntimeException('Configure a OpenAI ou a Anthropic em Integrações para gerar os commits.');
        }

        $plan = $this->plan($pending);

        // Índice limpo: cada commit leva só os arquivos do seu grupo, mesmo que algo já estivesse em stage.
        $this->git->run(['reset', '--quiet']);
        $created = [];
        foreach ($plan as $c) {
            $paths = [];
            foreach ($c['files'] as $f) {
                $paths[] = $f['path'];
                if ($f['from']) {
                    $paths[] = $f['from'];
                }
            }
            $this->git->run(['add', '--all', '--', ...array_values(array_unique($paths))]);
            if ($this->git->run(['diff', '--cached', '--quiet'], check: false)->successful()) {
                continue; // nada em stage para este grupo
            }
            $args = ['-c', 'user.name='.$user->name, '-c', 'user.email='.$user->email, 'commit', '--quiet', '-m', $c['subject']];
            if ($c['body'] !== '') {
                $args = [...$args, '-m', $c['body']];
            }
            $this->git->run($args);
            $created[] = ['sha' => $this->git->out(['rev-parse', '--short', 'HEAD']), 'message' => $c['subject'], 'files' => count($c['files'])];
        }
        if (! $created) {
            throw new RuntimeException('Nenhum commit foi criado.');
        }

        return ['commits' => $created];
    }

    /**
     * Pede à IA o agrupamento. Garante que cada arquivo pendente entra em exatamente um commit.
     *
     * @param  list<array{status: string, path: string, from: string|null}>  $pending
     * @return list<array{subject: string, body: string, files: list<array{status: string, path: string, from: string|null}>}>
     */
    public function plan(array $pending): array
    {
        $byPath = collect($pending)->keyBy('path');
        $schema = [
            'type' => 'object',
            'properties' => [
                'commits' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'subject' => ['type' => 'string'],
                            'body' => ['type' => 'string'],
                            'files' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['subject', 'body', 'files'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['commits'],
            'additionalProperties' => false,
        ];
        $system = 'Você organiza alterações de código em commits git para o ODSign (Laravel 13 + Inertia + Vue 3/TypeScript, SaaS brasileiro de '
            .'assinatura eletrônica). Agrupe os arquivos por assunto: cada commit deve representar uma mudança coerente (uma funcionalidade, uma '
            .'correção, um ajuste de layout, documentação, dependências). Separe assuntos independentes em commits diferentes; mantenha juntos '
            .'arquivos que só fazem sentido juntos (backend + frontend + teste da mesma funcionalidade). Use quantos commits forem necessários, sem '
            .'fragmentar demais (em geral de 1 a 12). Cada arquivo listado deve aparecer em exatamente um commit, com o caminho exatamente como '
            .'informado. Mensagens em português do Brasil: "subject" no imperativo, até 72 caracteres, sem ponto final (ex.: "Adiciona integração '
            .'com a Anthropic"); "body" opcional (string vazia se desnecessário) com 1 a 4 linhas explicando o porquê. Ordene os commits de forma '
            .'que dependências venham antes.';
        $data = $this->ai->json($system, $this->planContext($pending), $schema);

        $used = [];
        $commits = [];
        foreach ($data['commits'] ?? [] as $c) {
            $files = [];
            foreach ((array) ($c['files'] ?? []) as $path) {
                $path = trim((string) $path);
                if ($byPath->has($path) && ! isset($used[$path])) {
                    $used[$path] = true;
                    $files[] = $byPath[$path];
                }
            }
            $subject = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($c['subject'] ?? ''))), 0, 100);
            if ($files && $subject !== '') {
                $commits[] = ['subject' => $subject, 'body' => trim((string) ($c['body'] ?? '')), 'files' => $files];
            }
        }
        $left = $byPath->reject(fn ($f, $p) => isset($used[$p]))->values()->all();
        if ($left) {
            $commits[] = ['subject' => 'Inclui demais ajustes pendentes', 'body' => '', 'files' => $left];
        }

        return $commits;
    }

    /** @param  list<array{status: string, path: string, from: string|null}>  $pending */
    protected function planContext(array $pending): string
    {
        $list = implode("\n", array_map(fn ($f) => $f['status'].' '.$f['path'].($f['from'] ? " (de {$f['from']})" : ''), $pending));
        $out = "<arquivos_pendentes>\n{$list}\n</arquivos_pendentes>\n\n";
        $budget = self::CONTEXT_LIMIT - strlen($out);
        foreach ($pending as $f) {
            if ($budget <= 0) {
                $out .= "<!-- demais diffs omitidos por tamanho -->\n";
                break;
            }
            $chunk = "<arquivo caminho=\"{$f['path']}\" status=\"{$f['status']}\">\n".$this->fileSummary($f)."\n</arquivo>\n";
            $out .= $chunk;
            $budget -= strlen($chunk);
        }

        return $out."\nOrganize esses arquivos em commits.";
    }

    /** @param  array{status: string, path: string, from: string|null}  $f */
    protected function fileSummary(array $f): string
    {
        if (self::isPrivate($f['path'])) {
            return '(conteúdo não enviado)';
        }
        if ($f['status'] === '??') {
            $full = $this->git->path().'/'.$f['path'];
            if (! is_file($full) || filesize($full) > 200_000) {
                return '(arquivo novo grande ou binário)';
            }
            $content = (string) file_get_contents($full);

            return str_contains($content, "\0") ? '(arquivo novo binário)' : "(arquivo novo)\n".mb_strcut($content, 0, self::FILE_DIFF_LIMIT);
        }
        $diff = $this->git->run(['diff', '--no-color', '-U1', 'HEAD', '--', $f['path']], check: false)->output();

        return strlen($diff) > self::FILE_DIFF_LIMIT ? mb_strcut($diff, 0, self::FILE_DIFF_LIMIT)."\n(diff cortado)" : $diff;
    }

    /** Conteúdo que não vai para a IA (PRIVATE_PATHS e qualquer arquivo de ambiente). */
    public static function isPrivate(string $path): bool
    {
        foreach (self::PRIVATE_PATHS as $p) {
            if (str_starts_with($path, $p)) {
                return true;
            }
        }

        return self::isEnvFile($path);
    }

    /** .env, .env.local, config/.env.staging... (o .env.example, sem credenciais, pode ser versionado). */
    public static function isEnvFile(string $path): bool
    {
        $name = strtolower(basename($path));

        return ($name === '.env' || str_starts_with($name, '.env.')) && $name !== '.env.example';
    }

    /**
     * Busca o GitHub, integra o remoto se estiver à frente (com conflitos resolvidos pela IA) e faz push.
     *
     * @return array{merged: int, resolved: list<array{path: string, summary: string}>, pushed: int, message: string}
     */
    public function sync(): array
    {
        $branch = $this->ready('push');
        $this->git->fetch();
        [$merged, $resolved] = $this->integrate($branch, $this->git->aheadBehind());
        $ab = $this->git->aheadBehind();

        $pushed = 0;
        if ($ab['ahead'] > 0 || ! $ab['remote']) {
            $pushed = $ab['ahead'];
            $this->git->run(['push', '--quiet', 'origin', "HEAD:refs/heads/{$branch}"], auth: true, timeout: 180);
            $this->git->fetch();
        }

        $parts = [];
        if ($merged) {
            $parts[] = "{$merged} commit(s) do GitHub integrado(s)".($resolved ? ' ('.count($resolved).' conflito(s) resolvido(s) pela IA)' : '');
        }
        if ($pushed) {
            $parts[] = "{$pushed} commit(s) enviado(s) para origin/{$branch}";
        }
        $message = $parts ? ucfirst(implode('; ', $parts)).'.' : 'Já estava sincronizado com o GitHub.';
        if ($merged) {
            $message .= ' Vieram alterações do GitHub: confira dependências (composer/npm) e migrações no deploy.';
        }

        return ['merged' => $merged, 'resolved' => $resolved, 'pushed' => $pushed, 'message' => $message];
    }

    /**
     * Pull remote: busca o GitHub e integra aqui o que estiver lá e ainda não está no servidor, sem enviar nada. Sem
     * commits locais a enviar, é avanço rápido; com eles, merge (conflitos resolvidos pela IA, como no push).
     *
     * @return array{merged: int, resolved: list<array{path: string, summary: string}>, ahead: int, message: string}
     */
    public function pull(): array
    {
        $branch = $this->ready('pull');
        $this->git->fetch();
        $ab = $this->git->aheadBehind();
        if (! $ab['remote']) {
            throw new RuntimeException("O branch {$branch} ainda não existe no GitHub: não há o que trazer.");
        }
        [$merged, $resolved] = $this->integrate($branch, $ab);
        $ahead = $this->git->aheadBehind()['ahead'];
        if (! $merged) {
            $message = 'O servidor já estava em dia com o GitHub.';
        } else {
            $message = ucfirst("{$merged} commit(s) do GitHub integrado(s)").($resolved ? ' ('.count($resolved).' conflito(s) resolvido(s) pela IA)' : '').'.'
                .' Use "Alterar versão" para instalar as dependências, refazer o build do frontend e rodar as migrações.'
                .($ahead ? " Há {$ahead} commit(s) daqui a enviar com Push GitHub." : '');
        }

        return ['merged' => $merged, 'resolved' => $resolved, 'ahead' => $ahead, 'message' => $message];
    }

    /** Confere token, situação do repositório e pendências antes de push/pull; devolve o branch. */
    protected function ready(string $action): string
    {
        if (! $this->git->hasToken()) {
            throw new RuntimeException("Configure o token do GitHub em Integrações › GitHub para fazer {$action}.");
        }
        // Sem origin, HEAD destacado/branch inválido, operação interrompida ou conflito: nada é integrado nem enviado.
        if ($problem = $this->git->problem()) {
            throw new RuntimeException($problem);
        }
        if ($this->git->pending()) {
            throw new RuntimeException("Há alterações sem commit. Use \"Fazer commit\" antes do {$action}.");
        }

        return $this->git->branch();
    }

    /**
     * Integra refs/remotes/origin/<branch> quando o GitHub está à frente: avanço rápido sem commits locais; senão,
     * merge com os conflitos de conteúdo resolvidos pela IA (desfeito por inteiro se algum não for resolvido).
     *
     * @param  array{ahead: int, behind: int, remote: bool}  $ab
     * @return array{0: int, 1: list<array{path: string, summary: string}>}
     */
    protected function integrate(string $branch, array $ab): array
    {
        if ($ab['behind'] <= 0) {
            return [0, []];
        }
        $resolved = [];
        $mode = $ab['ahead'] > 0 ? '--no-edit' : '--ff-only';
        $res = $this->git->run(['-c', 'user.name=ODSign', '-c', 'user.email=deploy@odsign.local', 'merge', $mode, "refs/remotes/origin/{$branch}"], check: false);
        if (! $res->successful()) {
            // Caminho => status (UU, AA, UD...): só conflito de conteúdo vai para a IA.
            $conflicts = collect($this->git->pending())->filter(fn ($f) => in_array($f['status'], GitRepository::UNMERGED, true))->pluck('status', 'path')->all();
            if (! $conflicts) {
                $this->abortMerge();
                throw new RuntimeException('Falha ao integrar o GitHub: '.$this->git->clean($res->errorOutput() ?: $res->output()));
            }
            try {
                foreach ($conflicts as $path => $status) {
                    $resolved[] = $this->resolveConflict((string) $path, $status, $branch);
                }
                $this->git->run(['-c', 'user.name=ODSign', '-c', 'user.email=deploy@odsign.local', 'commit', '--no-edit', '--quiet']);
            } catch (\Throwable $e) {
                $this->abortMerge();
                throw new RuntimeException('Conflitos não resolvidos; o merge foi desfeito e nada foi alterado. '.$e->getMessage());
            }
        }

        return [$ab['behind'], $resolved];
    }

    /** @return array{path: string, summary: string} */
    protected function resolveConflict(string $path, string $status, string $branch): array
    {
        $full = $this->git->path().'/'.$path;
        // Excluído de um lado e alterado do outro (UD/DU/AU/UA/DD): o git deixa o arquivo sem marcadores e a IA
        // "resolveria" desfazendo a exclusão sem ninguém decidir.
        if (! in_array($status, ['UU', 'AA'], true) || ! is_file($full)) {
            throw new RuntimeException("{$path}: conflito de exclusão/renomeação precisa de resolução manual.");
        }
        if (self::isPrivate($path)) {
            throw new RuntimeException("{$path}: arquivo privado (o conteúdo não é enviado para a IA) precisa de resolução manual.");
        }
        $content = (string) file_get_contents($full);
        if (strlen($content) > self::CONFLICT_FILE_LIMIT || str_contains($content, "\0")) {
            throw new RuntimeException("{$path}: arquivo grande ou binário precisa de resolução manual.");
        }
        $ours = $this->git->out(['log', '-5', '--pretty=format:- %s', 'HEAD', '--', $path]);
        $theirs = $this->git->out(['log', '-5', '--pretty=format:- %s', "refs/remotes/origin/{$branch}", '--', $path]);

        $data = $this->ai->json(
            'Você resolve conflitos de merge git no código do ODSign (Laravel + Vue/TypeScript). Combine as duas versões preservando a intenção '
            .'de ambas; quando forem incompatíveis, prefira a versão local (HEAD) e mantenha o que o remoto acrescentou sem quebrar. Devolva o '
            .'arquivo completo resolvido, sem nenhum marcador de conflito (<<<<<<<, =======, >>>>>>>), mantendo a formatação original, e um resumo '
            .'curto em português do que foi decidido.',
            "<arquivo caminho=\"{$path}\">\n{$content}\n</arquivo>\n\n<commits_locais>\n{$ours}\n</commits_locais>\n\n<commits_remotos>\n{$theirs}\n</commits_remotos>",
            [
                'type' => 'object',
                'properties' => ['content' => ['type' => 'string'], 'summary' => ['type' => 'string']],
                'required' => ['content', 'summary'],
                'additionalProperties' => false,
            ],
            64000,
        );
        $resolved = (string) ($data['content'] ?? '');
        if (trim($resolved) === '' || preg_match('/^(<{7}|={7}|>{7})( |$)/m', $resolved)) {
            throw new RuntimeException("{$path}: a IA não conseguiu remover os marcadores de conflito.");
        }
        file_put_contents($full, $resolved);
        if (str_ends_with($path, '.php')) {
            $lint = Process::timeout(30)->run([Hosting::php(), '-l', $full]);
            if (! $lint->successful()) {
                throw new RuntimeException("{$path}: o arquivo resolvido tem erro de sintaxe PHP.");
            }
        }
        if (str_ends_with($path, '.json') && json_decode($resolved) === null) {
            throw new RuntimeException("{$path}: o arquivo resolvido não é um JSON válido.");
        }
        $this->git->run(['add', '--', $path]);

        return ['path' => $path, 'summary' => trim((string) ($data['summary'] ?? ''))];
    }

    protected function abortMerge(): void
    {
        $this->git->run(['merge', '--abort'], check: false);
    }
}

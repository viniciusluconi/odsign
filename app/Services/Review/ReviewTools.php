<?php

namespace App\Services\Review;

use App\Models\ModuleReview;
use RuntimeException;
use Throwable;

/**
 * Ferramentas da revisão de módulo e as regras de conclusão, compartilhadas pelos dois caminhos:
 * o laço próprio na API da Anthropic ({@see ReviewAgent}) e o servidor MCP usado pelo Claude Code na
 * conexão pela assinatura ({@see ReviewMcpServer}). "finish" só aceita "íntegro" depois de rodar todas as
 * verificações e conferir o registro em docs/modulos; "não íntegro" é recusado algumas vezes.
 *
 * Com a assinatura, o processo da revisão e o servidor MCP gravam a mesma revisão ao mesmo tempo: o log
 * é acrescentado direto no banco ({@see ModuleReview::appendLogNow()}) e a conclusão vale só para o primeiro.
 */
class ReviewTools
{
    /**
     * Uso de tokens gravado na revisão; null quando outro processo cuida dele (servidor MCP).
     *
     * @var array{input: int, output: int, cache_read: int, cache_write: int, turns: int}|null
     */
    public ?array $usage = null;

    /** @var array<string, array{ok: bool, output: string}> */
    protected array $lastChecks = [];

    protected int $naoIntegroRefusals = 0;

    public function __construct(protected ModuleReview $review, protected ReviewTarget $target, protected ReviewWorkspace $workspace, protected CheckRunner $checks) {}

    /**
     * Ferramentas oferecidas à IA, num formato neutro (cada caminho adapta ao seu).
     *
     * @return list<array{name: string, description: string, schema: array<string, mixed>}>
     */
    public function definitions(): array
    {
        $tool = fn (string $name, string $description, array $props, array $required) => [
            'name' => $name,
            'description' => $description,
            'schema' => ['type' => 'object', 'properties' => $props, 'required' => $required, 'additionalProperties' => false],
        ];
        $path = ['type' => 'string', 'description' => 'Caminho relativo à raiz do projeto.'];

        return [
            $tool('list_files', 'Lista arquivos do projeto (versionados e novos não ignorados) sob um caminho, com filtro opcional por padrão glob (ex.: "*.vue").', ['path' => $path, 'pattern' => ['type' => 'string']], []),
            $tool('read_file', 'Lê um arquivo com números de linha (até '.ReviewWorkspace::MAX_READ_LINES.' linhas por chamada; use offset/limit para arquivos grandes).', ['path' => $path, 'offset' => ['type' => 'integer', 'description' => 'Primeira linha (1 = início).'], 'limit' => ['type' => 'integer']], ['path']),
            $tool('search', 'Busca por expressão regular (git grep -E) no projeto. Devolve arquivo:linha:conteúdo.', ['pattern' => ['type' => 'string'], 'path' => $path, 'glob' => ['type' => 'string', 'description' => 'Filtro de arquivos, ex.: "*.php".']], ['pattern']),
            $tool('write_file', 'Cria ou substitui um arquivo inteiro. Para mudanças pontuais prefira edit_file.', ['path' => $path, 'content' => ['type' => 'string']], ['path', 'content']),
            $tool('edit_file', 'Substitui um trecho exato de um arquivo. old_string deve existir uma única vez (ou use replace_all).', ['path' => $path, 'old_string' => ['type' => 'string'], 'new_string' => ['type' => 'string'], 'replace_all' => ['type' => 'boolean']], ['path', 'old_string', 'new_string']),
            $tool('delete_file', 'Remove um arquivo do projeto.', ['path' => $path], ['path']),
            $tool('review_diff', 'Mostra o diff das alterações feitas NESTA revisão (todas, ou só de um arquivo).', ['path' => $path], []),
            $tool('run_check', 'Roda uma verificação do projeto e devolve PASSOU/FALHOU com a saída. Opções: '.implode('; ', array_map(fn ($k, $v) => "{$k} = {$v}", array_keys(CheckRunner::CHECKS), CheckRunner::CHECKS)).'.', ['check' => ['type' => 'string', 'enum' => array_keys(CheckRunner::CHECKS)], 'filter' => ['type' => 'string', 'description' => 'Só para php_tests: filtro de testes (--filter).']], ['check']),
            $tool('finish', 'Conclui a revisão. Com status "integro", o sistema roda todas as verificações e confere o registro de integridade na documentação antes de aceitar.', [
                'status' => ['type' => 'string', 'enum' => ['integro', 'nao_integro']],
                'summary' => ['type' => 'string', 'description' => 'Resumo final da revisão para o painel (o que foi verificado, o que foi corrigido, status).'],
                'findings' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'title' => ['type' => 'string'],
                    'severity' => ['type' => 'string', 'enum' => ['alta', 'media', 'baixa']],
                    'file' => ['type' => 'string'],
                    'fixed' => ['type' => 'boolean'],
                    'detail' => ['type' => 'string'],
                ], 'required' => ['title', 'severity', 'fixed'], 'additionalProperties' => false]],
            ], ['status', 'summary', 'findings']),
        ];
    }

    /**
     * Executa uma ferramenta.
     *
     * @return array{0: string, 1: bool, 2: bool} [conteúdo do resultado, é erro, revisão concluída]
     */
    public function dispatch(string $name, mixed $input, bool $truncated = false): array
    {
        try {
            if ($truncated || ! is_array($input)) {
                throw new RuntimeException('Entrada da ferramenta incompleta (resposta cortada). Repita a chamada, com conteúdo menor.');
            }
            $str = function (string $key, bool $required = true) use ($input): ?string {
                $v = $input[$key] ?? null;
                if ($v === null && ! $required) {
                    return null;
                }
                if (! is_string($v) || ($required && $v === '' && $key !== 'new_string' && $key !== 'content')) {
                    throw new RuntimeException("Parâmetro \"{$key}\" ausente ou inválido.");
                }

                return $v;
            };
            $int = fn (string $key) => isset($input[$key]) && is_numeric($input[$key]) ? (int) $input[$key] : null;

            $this->log('→ '.$name.' '.mb_strimwidth($this->describe($name, $input), 0, 200, '…'));
            $out = match ($name) {
                'list_files' => $this->workspace->listFiles($str('path', false) ?? '', $str('pattern', false)),
                'read_file' => $this->workspace->read($str('path'), $int('offset') ?? 1, $int('limit')),
                'search' => $this->workspace->search($str('pattern'), $str('path', false) ?? '', $str('glob', false)),
                'write_file' => $this->workspace->write($str('path'), $str('content')),
                'edit_file' => $this->workspace->edit($str('path'), $str('old_string'), $str('new_string'), (bool) ($input['replace_all'] ?? false)),
                'delete_file' => $this->workspace->delete($str('path')),
                'review_diff' => $this->workspace->diff($str('path', false)),
                'run_check' => $this->runCheck($str('check'), $str('filter', false)),
                'finish' => $this->tryFinish($input),
                default => throw new RuntimeException("Ferramenta desconhecida: {$name}"),
            };
            if ($name === 'finish') {
                return [$out['message'], ! $out['done'], $out['done']];
            }

            return [$out, false, false];
        } catch (Throwable $e) {
            $this->log('  ✗ '.mb_strimwidth($e->getMessage(), 0, 300, '…'));

            return ['Erro: '.$e->getMessage(), true, false];
        }
    }

    protected function runCheck(string $check, ?string $filter): string
    {
        if (! isset(CheckRunner::CHECKS[$check])) {
            throw new RuntimeException('Verificação desconhecida. Use: '.implode(', ', array_keys(CheckRunner::CHECKS)));
        }
        $this->heartbeat();
        $r = $this->checks->run($check, $check === 'php_tests' ? $filter : null);
        $this->log('  '.($r['ok'] ? '✓' : '✗').' '.CheckRunner::CHECKS[$check].($filter && $check === 'php_tests' ? " (filtro {$filter})" : ''));

        return ($r['ok'] ? 'PASSOU' : 'FALHOU')."\n".$r['output'];
    }

    /**
     * finish: valida a conclusão. "integro" só é aceito com todas as verificações passando e o registro
     * de integridade gravado nesta revisão; "nao_integro" é recusado algumas vezes (a IA deve continuar).
     *
     * @param  array<string, mixed>  $input
     * @return array{done: bool, message: string}
     */
    protected function tryFinish(array $input): array
    {
        $status = $input['status'] ?? null;
        $summary = trim((string) ($input['summary'] ?? ''));
        $findings = array_values(array_filter((array) ($input['findings'] ?? []), 'is_array'));
        if (! in_array($status, ['integro', 'nao_integro'], true) || $summary === '') {
            throw new RuntimeException('Informe status ("integro" ou "nao_integro") e summary.');
        }

        if ($status === 'nao_integro') {
            if ($this->naoIntegroRefusals < ReviewAgent::NAO_INTEGRO_RETRIES) {
                $this->naoIntegroRefusals++;
                $this->log('Conclusão "não íntegro" recusada: a IA deve continuar a busca.');

                return ['done' => false, 'message' => 'Conclusão "nao_integro" não aceita: a revisão deve continuar até '.$this->target->noun().' ficar íntegr'.($this->target->isIntegration() ? 'a' : 'o').'. Investigue a causa raiz do que falta, corrija e chame finish de novo. (Se for realmente impossível corrigir dentro do código, explique o motivo concreto no summary na próxima tentativa.)'];
            }

            return $this->concluded($this->finish('nao_integro', $summary, $findings), 'Revisão encerrada como não íntegra.');
        }

        $doc = $this->docPath();
        $changed = $this->workspace->changedFiles();
        if (! in_array($doc, $changed, true) || ! is_file($this->workspace->root().'/'.$doc)) {
            $this->log('Conclusão "íntegro" recusada: falta o registro de integridade.');

            return ['done' => false, 'message' => "Registro de integridade ausente: atualize {$doc} nesta revisão (data, achados, correções, verificações e status) e chame finish de novo."];
        }

        $this->log('Validação final: rodando todas as verificações…');
        $this->heartbeat();
        $this->lastChecks = $this->checks->all();
        $problems = [];
        foreach ($this->lastChecks as $check => $r) {
            $this->log('  '.($r['ok'] ? '✓' : '✗').' '.CheckRunner::CHECKS[$check]);
            if (! $r['ok']) {
                $problems[] = CheckRunner::CHECKS[$check]." FALHOU:\n".mb_substr($r['output'], -6000);
            }
        }

        if ($problems) {
            $this->log('Conclusão "íntegro" recusada: '.count($problems).' pendência(s); a IA continua.');

            return ['done' => false, 'message' => "Ainda não está íntegro. Corrija e chame finish de novo:\n\n".implode("\n\n", $problems)];
        }

        return $this->concluded($this->finish('integro', $summary, $findings), 'Revisão concluída: '.$this->target->noun().' está íntegr'.($this->target->isIntegration() ? 'a' : 'o').'.');
    }

    /** @return array{done: bool, message: string} */
    protected function concluded(bool $recorded, string $message): array
    {
        return ['done' => true, 'message' => $recorded ? $message : 'A revisão já tinha sido encerrada (cancelada ou por tempo); esta conclusão não foi registrada.'];
    }

    /**
     * Grava a conclusão. Só o primeiro a concluir grava (com a assinatura, o servidor MCP e o processo
     * da revisão podem tentar ao mesmo tempo, por exemplo num cancelamento durante a validação final).
     *
     * @param  list<array<string, mixed>>  $findings
     */
    public function finish(string $status, string $summary, array $findings = []): bool
    {
        if (! ModuleReview::whereKey($this->review->getKey())->whereNull('finished_at')->update(['finished_at' => now()])) {
            return false;
        }
        $this->review->fill([
            'status' => $status,
            'summary' => $summary,
            'findings' => array_map(fn ($f) => [
                'title' => mb_substr((string) ($f['title'] ?? ''), 0, 300),
                'severity' => in_array($f['severity'] ?? null, ['alta', 'media', 'baixa'], true) ? $f['severity'] : 'media',
                'file' => isset($f['file']) ? mb_substr((string) $f['file'], 0, 300) : null,
                'fixed' => (bool) ($f['fixed'] ?? false),
                'detail' => mb_substr((string) ($f['detail'] ?? ''), 0, 2000),
            ], $findings),
            'changed_files' => $this->workspace->changedFiles(),
            'checks' => array_map(fn ($r) => ['ok' => $r['ok'], 'output' => mb_substr($r['output'], -4000)], $this->lastChecks),
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ] + ($this->usage !== null ? ['usage' => $this->usage] : []));
        $this->review->save();
        $this->review->appendLogNow('Concluída: '.ModuleReview::STATUSES[$status].'.');

        return true;
    }

    public function log(string $line): void
    {
        $this->review->appendLogNow($line);
        if ($this->usage !== null) {
            $this->review->forceFill(['usage' => $this->usage])->save();
        }
    }

    public function heartbeat(): void
    {
        $this->review->forceFill(['heartbeat_at' => now()])->save();
    }

    public function docPath(): string
    {
        return $this->target->docPath;
    }

    protected function describe(string $name, array $input): string
    {
        return match ($name) {
            'run_check' => ($input['check'] ?? '').(isset($input['filter']) ? ' '.$input['filter'] : ''),
            'search' => ($input['pattern'] ?? '').(isset($input['path']) ? ' em '.$input['path'] : ''),
            'finish' => (string) ($input['status'] ?? ''),
            default => (string) ($input['path'] ?? ''),
        };
    }
}

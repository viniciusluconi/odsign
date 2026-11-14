<?php

namespace App\Services\Ai;

use App\Models\AppRelease;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gera "Notas da revisão" e "Alterações realizadas" do modal de troca de versão a partir do que mudou
 * no repositório desde a última versão publicada (commits, arquivos e diff), usando a integração Anthropic.
 */
class ReleaseNotesGenerator
{
    /** Limite do diff enviado ao modelo (caracteres). */
    public const DIFF_LIMIT = 120_000;

    /** Caminhos que não ajudam a descrever a versão (ou não devem sair do servidor). */
    public const EXCLUDE = [
        ':(exclude)composer.lock', ':(exclude)package-lock.json', ':(exclude)public/build',
        ':(exclude)docs/engenharia-reversa', ':(exclude)*.min.js', ':(exclude)*.map', ':(exclude).env*',
    ];

    public function __construct(protected AnthropicService $ai, protected ?string $repo = null) {}

    /**
     * @param  'notes'|'changes'  $kind
     * @param  array{version?: string|null, current?: string|null, notes?: string|null, changes?: string|null}  $input
     */
    public function generate(string $kind, array $input): string
    {
        $context = $this->context();
        if (trim($context['log'].$context['files'].$context['diff']) === '') {
            throw new RuntimeException('Nenhuma alteração encontrada no repositório desde a última versão.');
        }

        $text = $this->ai->complete($this->system($kind), $this->prompt($kind, $input, $context));

        return $kind === 'changes' ? $this->cleanList($text) : Str::limit($text, 5000, '');
    }

    /** @return array{since: string|null, log: string, files: string, diff: string, truncated: bool} */
    public function context(): array
    {
        $since = AppRelease::where('status', 'success')->latest('id')->value('created_at');
        $base = $since ? trim($this->git(['rev-list', '-1', '--before='.$since->toIso8601String(), 'HEAD'])) : '';

        $log = $since
            ? $this->git(['log', '--no-merges', '--since='.$since->toIso8601String(), '--pretty=format:- %s%n%b', '-n', '200'])
            : $this->git(['log', '--no-merges', '--pretty=format:- %s%n%b', '-n', '30']);

        // Diff da árvore de trabalho contra a base: cobre commits desde a última versão e o que ainda não foi commitado.
        $ref = $base !== '' ? $base : 'HEAD';
        $files = trim($this->git(['diff', '--stat=200', $ref, '--', '.', ...self::EXCLUDE])."\n".$this->untracked());
        $diff = $this->git(['diff', '--no-color', '-U2', $ref, '--', '.', ...self::EXCLUDE]);
        $truncated = strlen($diff) > self::DIFF_LIMIT;

        return [
            'since' => $since?->toDateTimeString(),
            'log' => trim($log),
            'files' => $files,
            'diff' => $truncated ? substr($diff, 0, self::DIFF_LIMIT) : $diff,
            'truncated' => $truncated,
        ];
    }

    protected function untracked(): string
    {
        $out = $this->git(['ls-files', '--others', '--exclude-standard', '--', '.', ...self::EXCLUDE]);
        $list = array_filter(array_map('trim', explode("\n", $out)));

        return $list ? "Arquivos novos ainda não versionados:\n".implode("\n", array_slice($list, 0, 200)) : '';
    }

    /** @param  string[]  $args */
    protected function git(array $args): string
    {
        $res = Process::path($this->repo ?? base_path())->timeout(30)->run(['git', '-c', 'safe.directory=*', '-c', 'core.quotePath=false', ...$args]);
        if (! $res->successful()) {
            throw new RuntimeException('Não foi possível ler o histórico do git: '.Str::limit(trim($res->errorOutput()), 200));
        }

        return $res->output();
    }

    protected function system(string $kind): string
    {
        $common = 'Você redige textos de versão do ODSign, um SaaS brasileiro de assinatura eletrônica de documentos (envelopes, modelos, contatos, '
            .'assinatura pública, painel Superadmin com contas, planos, cobranças e integrações). Escreva em português do Brasil, em linguagem clara '
            .'para administradores do sistema, focando no efeito para quem usa o produto e não em detalhes de código (nomes de arquivos, classes ou '
            .'funções só quando não houver outra forma de explicar). Baseie-se apenas nas alterações fornecidas; não invente funcionalidades. '
            .'Responda somente com o texto pedido, sem título, introdução, comentários ou Markdown.';

        return $kind === 'notes'
            ? $common.' Tarefa: escrever as "Notas da revisão": um resumo da versão em 1 a 3 parágrafos curtos (no máximo 800 caracteres no total) '
                .'cobrindo o objetivo da versão, o impacto para os usuários e observações relevantes (migrações, configurações novas, cuidados no deploy).'
            : $common.' Tarefa: listar as "Alterações realizadas": uma alteração por linha, sem marcadores, numeração ou linhas em branco, cada uma '
                .'com uma frase curta começando por verbo ou substantivo (ex.: "Correção do alinhamento do ícone de busca"). Agrupe mudanças pequenas '
                .'relacionadas na mesma linha, ordene da mais relevante para a menos relevante e use no máximo 25 linhas. Essas linhas vão para o CHANGELOG.md.';
    }

    protected function prompt(string $kind, array $input, array $context): string
    {
        $parts = [
            '<versao atual="'.e($input['current'] ?? '').'" nova="'.e($input['version'] ?? '').'" />',
            '<ultima_versao_publicada>'.($context['since'] ?? 'nenhuma registrada; considere o histórico recente').'</ultima_versao_publicada>',
            "<commits>\n".($context['log'] ?: '(nenhum commit novo)')."\n</commits>",
            "<arquivos_alterados>\n".($context['files'] ?: '(nenhum)')."\n</arquivos_alterados>",
            '<diff'.($context['truncated'] ? ' truncado="sim"' : '').">\n".$context['diff']."\n</diff>",
        ];
        // O outro campo, se já preenchido, ajuda a manter os dois textos coerentes.
        if ($kind === 'notes' && trim((string) ($input['changes'] ?? '')) !== '') {
            $parts[] = "<alteracoes_ja_listadas>\n".trim($input['changes'])."\n</alteracoes_ja_listadas>";
        }
        if ($kind === 'changes' && trim((string) ($input['notes'] ?? '')) !== '') {
            $parts[] = "<notas_ja_escritas>\n".trim($input['notes'])."\n</notas_ja_escritas>";
        }
        $parts[] = $kind === 'notes' ? 'Escreva as Notas da revisão desta versão.' : 'Liste as Alterações realizadas nesta versão.';

        return implode("\n\n", $parts);
    }

    protected function cleanList(string $text): string
    {
        return collect(preg_split('/\R/', $text))
            ->map(fn ($l) => trim(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $l)))
            ->filter()->take(40)->implode("\n");
    }
}

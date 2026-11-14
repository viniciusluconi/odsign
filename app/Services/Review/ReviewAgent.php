<?php

namespace App\Services\Review;

use Anthropic\Lib\Streaming\MessageAccumulator;
use App\Models\ModuleReview;
use App\Services\Ai\AnthropicService;
use App\Support\Dates;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Revisão de um módulo pela IA: lê o código local, corrige o que encontrar, roda as verificações e
 * registra a integridade em docs/modulos/<módulo>.md. Só conclui como "Íntegro" depois que a ferramenta
 * finish roda todas as verificações e confere o registro na documentação; caso contrário devolve as
 * falhas à IA, que continua. Não faz commit, push nem redeploy: as ferramentas ({@see ReviewTools})
 * não oferecem git de escrita nem comandos livres.
 *
 * Dois caminhos, conforme a conexão da integração Anthropic:
 * - api: laço de ferramentas próprio na API de mensagens ({@see loop()});
 * - subscription: o Claude Code CLI roda uma vez, só com as mesmas ferramentas servidas pelo
 *   servidor MCP do ODSign ({@see ReviewMcpServer}); este processo acompanha o stream-json, o
 *   cancelamento e o prazo ({@see runCli()}).
 */
class ReviewAgent
{
    public const MAX_TURNS = 250;

    public const MAX_MINUTES = 150;

    /** Quantas vezes o laço recusa um "não íntegro" e manda a IA continuar antes de aceitar. */
    public const NAO_INTEGRO_RETRIES = 2;

    public const MIN_EFFORT = 'high';

    /** Com a assinatura: depois do finish, quanto tempo o CLI tem para encerrar sozinho (segundos). */
    public const CLI_GRACE_SECONDS = 120;

    /** Com a assinatura: quantas vezes a revisão pede para a IA continuar quando ela para sem chamar finish. */
    public const CLI_MAX_NUDGES = 10;

    protected ModuleReview $review;

    protected ReviewTarget $target;

    protected ReviewTools $tools;

    public function __construct(protected AnthropicService $ai, protected ReviewWorkspace $workspace, protected CheckRunner $checks) {}

    public function run(ModuleReview $review): ModuleReview
    {
        $this->review = $review;
        $this->target = ReviewTarget::find($review->feature_key) ?? throw new RuntimeException("Módulo ou integração não encontrado: {$review->feature_key}.");
        $this->tools = new ReviewTools($review, $this->target, $this->workspace, $this->checks);
        $this->tools->usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0, 'turns' => 0];
        $subscription = $this->ai->mode() === 'subscription';
        $review->fill(['model' => $this->ai->model(), 'started_at' => $review->started_at ?? now(), 'heartbeat_at' => now()])->save();
        $this->tools->log("Revisão de {$this->target->name} ({$this->target->key}) com {$this->ai->model()}, esforço {$this->effort()}".($subscription ? ', pela assinatura Claude (Claude Code).' : '.'));

        try {
            $subscription ? $this->runCli() : $this->loop();
        } catch (Throwable $e) {
            report($e);
            $this->tools->finish('error', 'A revisão foi interrompida por um erro: '.mb_substr($e->getMessage(), 0, 500));
        }

        return $this->review->refresh();
    }

    protected function loop(): void
    {
        $messages = [['role' => 'user', 'content' => $this->modulePrompt()]];
        $deadline = now()->addMinutes(self::MAX_MINUTES);

        for ($turn = 1; $turn <= self::MAX_TURNS; $turn++) {
            if ($this->review->fresh()?->cancel_requested) {
                $this->tools->finish('canceled', 'Revisão cancelada pelo usuário. As alterações feitas até aqui continuam no código local.');

                return;
            }
            if (now()->greaterThan($deadline)) {
                $this->tools->finish('nao_integro', 'Tempo máximo da revisão ('.self::MAX_MINUTES.' min) atingido antes de concluir como íntegro.');

                return;
            }

            $response = $this->callModel($messages);
            $this->tools->usage['turns']++;
            foreach (['input', 'output', 'cache_read', 'cache_write'] as $k) {
                $this->tools->usage[$k] += $response['usage'][$k] ?? 0;
            }
            if (trim($response['text']) !== '') {
                $this->tools->log('IA: '.mb_strimwidth(trim($response['text']), 0, 600, '…'));
            }
            $messages[] = ['role' => 'assistant', 'content' => $response['content']];

            if ($response['stop'] === 'refusal') {
                $this->tools->finish('error', 'O modelo recusou continuar a revisão.');

                return;
            }
            if (! $response['tools']) {
                // Sem ferramenta: a IA parou sem chamar finish. Pede para seguir até concluir.
                $messages[] = ['role' => 'user', 'content' => $response['stop'] === 'max_tokens'
                    ? 'Sua resposta foi cortada pelo limite de tamanho. Continue, em passos menores (edite arquivos grandes com edit_file).'
                    : 'Continue a revisão. Quando terminar, chame a ferramenta finish (a revisão só termina por ela).'];

                continue;
            }

            $results = [];
            $done = false;
            foreach ($response['tools'] as $call) {
                [$content, $isError, $finished] = $this->tools->dispatch($call['name'], $call['input'], $response['stop'] === 'max_tokens');
                $results[] = ['type' => 'tool_result', 'toolUseID' => $call['id'], 'content' => $content] + ($isError ? ['isError' => true] : []);
                $done = $done || $finished;
            }
            if ($done) {
                return;
            }
            $messages[] = ['role' => 'user', 'content' => $results];
            $this->tools->heartbeat();
        }

        $this->tools->finish('nao_integro', 'Limite de '.self::MAX_TURNS.' passos atingido antes de concluir como íntegro.');
    }

    /**
     * Uma chamada ao modelo (streaming). Devolve o conteúdo original (para reenviar sem alteração),
     * as chamadas de ferramenta, o texto e o uso de tokens.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return array{content: mixed, stop: ?string, tools: list<array{id: string, name: string, input: mixed}>, text: string, usage: array<string, int>}
     */
    protected function callModel(array $messages): array
    {
        $acc = MessageAccumulator::forBetaMessages();
        $stream = $this->ai->client(timeout: 900)->beta->messages->createStream(
            maxTokens: 64000,
            messages: $messages,
            model: $this->ai->model(),
            system: $this->systemPrompt(),
            tools: $this->apiTools(),
            cacheControl: ['type' => 'ephemeral'],
            contextManagement: ['edits' => [[
                'type' => 'clear_tool_uses_20250919',
                'trigger' => ['type' => 'input_tokens', 'value' => 160000],
                'keep' => ['type' => 'tool_uses', 'value' => 12],
                'excludeTools' => ['finish'],
            ]]],
            outputConfig: ['effort' => $this->effort()],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01', 'context-management-2025-06-27'],
        );
        foreach ($stream as $event) {
            $acc->accumulate($event);
        }
        $message = $acc->message();

        $tools = [];
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'tool_use') {
                $tools[] = ['id' => $block->id, 'name' => $block->name, 'input' => $block->input];
            } elseif ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $u = $message->usage;

        return [
            'content' => $message->content,
            'stop' => is_string($message->stopReason) ? $message->stopReason : $message->stopReason?->value,
            'tools' => $tools,
            'text' => $text,
            'usage' => ['input' => (int) $u->inputTokens, 'output' => (int) $u->outputTokens, 'cache_read' => (int) $u->cacheReadInputTokens, 'cache_write' => (int) $u->cacheCreationInputTokens],
        ];
    }

    /**
     * Revisão pela assinatura: uma sessão do Claude Code com as ferramentas do servidor MCP do ODSign.
     * Quem executa as ferramentas e grava a conclusão (finish) é o servidor MCP, outro processo; aqui
     * fica o acompanhamento: log do andamento, uso de tokens, sinal de vida, cancelamento e prazo.
     */
    protected function runCli(): void
    {
        $cli = $this->ai->cli();
        $deadline = now()->addMinutes(self::MAX_MINUTES);
        /** @var array{0: string, 1: string}|null $abort [status, resumo] */
        $abort = null;
        $finishedAt = null;
        $lastBeat = time();
        $nudges = 0;
        $connected = false;
        /** @var array<string, array<string, int>> $perMessage uso por mensagem (o stream repete a mensagem a cada bloco) */
        $perMessage = [];

        $onEvent = function (array $e) use (&$abort, &$perMessage, &$connected) {
            $type = $e['type'] ?? null;
            if ($type === 'system' && ($e['subtype'] ?? null) === 'init') {
                // Um "init" por mensagem da conversa (a inicial e cada pedido para continuar).
                $server = collect((array) ($e['mcp_servers'] ?? []))->firstWhere('name', ReviewMcpServer::NAME);
                if (($server['status'] ?? null) !== 'connected') {
                    $abort = ['error', 'O servidor de ferramentas da revisão (MCP) não iniciou no Claude Code (situação: '.($server['status'] ?? 'ausente').'). Veja storage/logs/laravel.log.'];
                } elseif (! $connected) {
                    $connected = true;
                    $this->tools->log('Claude Code '.($e['claude_code_version'] ?? '').' conectado às ferramentas da revisão.');
                }
            } elseif ($type === 'system' && ($e['subtype'] ?? null) === 'api_retry') {
                $this->tools->log('API: nova tentativa '.($e['attempt'] ?? '?').'/'.($e['max_retries'] ?? '?').' ('.trim(($e['error_status'] ?? '').' '.($e['error'] ?? '')).').');
            } elseif ($type === 'assistant' && is_array($e['message'] ?? null)) {
                $m = $e['message'];
                if (($e['is_api_error_message'] ?? false) || ($m['model'] ?? null) === '<synthetic>') {
                    // Mensagem gerada pelo próprio CLI (falha de API), não pela IA: sem uso de tokens.
                    $this->tools->log('Claude Code: '.mb_strimwidth(trim((string) ($m['content'][0]['text'] ?? '')), 0, 300, '…'));

                    return;
                }
                $perMessage[(string) ($m['id'] ?? count($perMessage))] = $this->cliUsage((array) ($m['usage'] ?? []));
                $this->tools->usage = $this->sumUsage($perMessage, count($perMessage));
                $text = trim(implode("\n", array_map(fn ($b) => (string) ($b['text'] ?? ''), array_filter((array) ($m['content'] ?? []), fn ($b) => ($b['type'] ?? null) === 'text'))));
                if ($text !== '') {
                    $this->tools->log('IA: '.mb_strimwidth($text, 0, 600, '…'));
                }
            }
        };

        // Fim de uma resposta sem a revisão concluída: pede para continuar na mesma conversa, como o laço da API.
        $onResult = function (array $result) use (&$abort, &$nudges): ?string {
            $subtype = (string) ($result['subtype'] ?? '');
            $failed = ($result['is_error'] ?? false) || str_starts_with($subtype, 'error');
            if ($abort || $failed || ModuleReview::whereKey($this->review->getKey())->whereNotNull('finished_at')->exists()) {
                return null;
            }
            if ($nudges >= self::CLI_MAX_NUDGES || ($this->tools->usage['turns'] ?? 0) >= self::MAX_TURNS) {
                return null;
            }
            $nudges++;
            $this->tools->log('A IA parou sem chamar finish: pedido para continuar ('.$nudges.'/'.self::CLI_MAX_NUDGES.').');

            return $this->nudge($nudges);
        };

        $tick = function () use (&$abort, &$finishedAt, &$lastBeat, $deadline): ?string {
            if ($abort) {
                return $abort[1];
            }
            $state = ModuleReview::whereKey($this->review->getKey())->first(['id', 'cancel_requested', 'finished_at']);
            if ($state?->finished_at) {
                // Concluída pelo finish: o CLI costuma encerrar logo; se demorar, encerra aqui.
                $finishedAt ??= time();

                return time() - $finishedAt > self::CLI_GRACE_SECONDS ? 'concluída' : null;
            }
            if ($state?->cancel_requested) {
                $abort = ['canceled', 'Revisão cancelada pelo usuário. As alterações feitas até aqui continuam no código local.'];

                return $abort[1];
            }
            if (now()->greaterThan($deadline)) {
                $abort = ['nao_integro', 'Tempo máximo da revisão ('.self::MAX_MINUTES.' min) atingido antes de concluir como íntegro.'];

                return $abort[1];
            }
            if (time() - $lastBeat >= 30) {
                $lastBeat = time();
                $this->tools->heartbeat();
            }

            return null;
        };

        $out = $cli->session(
            $this->systemPrompt()."\n\nNesta sessão as ferramentas aparecem com o prefixo mcp__".ReviewMcpServer::NAME.'__ (por exemplo mcp__'.ReviewMcpServer::NAME.'__finish); não há outras.',
            $this->modulePrompt(),
            $this->ai->model(),
            $this->effort(),
            [ReviewMcpServer::NAME => ReviewMcpServer::config($this->review)],
            array_map(fn (array $t) => ReviewMcpServer::toolName($t['name']), $this->tools->definitions()),
            self::MAX_TURNS,
            self::MAX_MINUTES * 60,
            $onEvent,
            $tick,
            $onResult,
        );

        // O servidor MCP gravou a revisão (edições, conclusão): relê antes de completar.
        $this->workspace->reload();
        $this->review->refresh();
        $this->review->forceFill(['usage' => $this->tools->usage])->save();
        if ($this->review->finished_at) {
            return;
        }
        if ($abort) {
            $this->tools->finish($abort[0], $abort[1]);

            return;
        }

        $result = (array) $out['result'];
        $subtype = (string) ($result['subtype'] ?? '');
        if ($subtype === 'error_max_turns' || ($this->tools->usage['turns'] ?? 0) >= self::MAX_TURNS) {
            $this->tools->finish('nao_integro', 'Limite de '.self::MAX_TURNS.' passos atingido antes de concluir como íntegro.');
        } elseif (($result['is_error'] ?? false) || str_starts_with($subtype, 'error')) {
            $this->tools->finish('error', 'A revisão foi interrompida: '.$cli->explain($result, $out['stderr']));
        } else {
            $last = trim((string) ($result['result'] ?? ''));
            $this->tools->finish('nao_integro', 'A IA encerrou a sessão sem chamar finish'.($nudges ? ", mesmo depois de {$nudges} pedido(s) para continuar" : '').' (a revisão só termina por ela), então o módulo não foi validado como íntegro. As alterações feitas até aqui continuam no código local.'.($last !== '' ? ' Última mensagem da IA: '.mb_strimwidth($last, 0, 500, '…') : ''));
        }
    }

    /** Mensagem para a IA continuar quando ela para sem chamar finish (mesma conversa, pela assinatura). */
    protected function nudge(int $attempt): string
    {
        return 'Continue a revisão. Quando terminar, chame a ferramenta mcp__'.ReviewMcpServer::NAME.'__finish (a revisão só termina por ela).';
    }

    /**
     * @param  array<string, mixed>  $u  uso no formato da API (input_tokens…)
     * @return array{input: int, output: int, cache_read: int, cache_write: int}
     */
    protected function cliUsage(array $u): array
    {
        return [
            'input' => (int) ($u['input_tokens'] ?? 0),
            'output' => (int) ($u['output_tokens'] ?? 0),
            'cache_read' => (int) ($u['cache_read_input_tokens'] ?? 0),
            'cache_write' => (int) ($u['cache_creation_input_tokens'] ?? 0),
        ];
    }

    /**
     * @param  array<string, array<string, int>>  $perMessage
     * @return array{input: int, output: int, cache_read: int, cache_write: int, turns: int}
     */
    protected function sumUsage(array $perMessage, int $turns): array
    {
        $sum = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0, 'turns' => $turns];
        foreach ($perMessage as $u) {
            foreach (['input', 'output', 'cache_read', 'cache_write'] as $k) {
                $sum[$k] += $u[$k] ?? 0;
            }
        }

        return $sum;
    }

    protected function effort(): string
    {
        $levels = array_keys(AnthropicService::EFFORTS);

        return array_search($this->ai->effort(), $levels, true) < array_search(self::MIN_EFFORT, $levels, true) ? self::MIN_EFFORT : $this->ai->effort();
    }

    public function docPath(): string
    {
        return $this->tools->docPath();
    }

    protected function systemPrompt(): string
    {
        $rules = trim((string) @file_get_contents($this->workspace->root().'/CLAUDE.md'));
        $what = $this->target->isIntegration() ? 'uma integração externa' : 'um módulo';
        $it = $this->target->isIntegration() ? 'a integração revisada' : 'o módulo revisado';
        $integration = $this->target->isIntegration()
            ? "\n        - Integração externa: revise o código que fala com o serviço externo e todos os pontos do sistema que o usam. Nunca chame o serviço real (sem rede para APIs externas): teste com Http::fake, Storage::fake, Mail::fake ou Queue::fake. Credenciais nunca aparecem em logs, mensagens ou respostas."
            : '';

        return <<<TXT
        Você é um engenheiro sênior revisando {$what} do ODSign (plataforma de assinatura eletrônica em Laravel 13 + Inertia 2 + Vue 3/TypeScript + Tailwind 4). Trabalha direto no código local, na branch main, por meio das ferramentas disponíveis. Escreva em português do Brasil.

        Objetivo: deixar {$it} ÍNTEGRO, ou seja: sem bugs conhecidos, coerente com o restante do sistema, seguro (autorização, isolamento multi-tenant, validação de entrada, dados sensíveis), coberto por testes nos pontos críticos, com todas as verificações passando e com a integridade registrada na documentação.

        Como trabalhar:
        - Comece entendendo {$this->target->noun()}: rotas, controllers, serviços, modelos, páginas/componentes Vue, testes e documentação ligados a ele. Use search e read_file; não suponha o conteúdo de um arquivo sem lê-lo.
        - Procure problemas reais: erros de lógica, casos de borda, falhas de autorização ou de isolamento entre contas, validações faltando, inconsistências entre backend e frontend, textos/estados de interface quebrados, testes ausentes ou frágeis, código morto que atrapalha.
        - Corrija o que encontrar, com a menor mudança correta, no estilo do código existente. Adicione ou ajuste testes que cubram as correções. Não refatore por gosto nem mexa em outros módulos além do necessário para a correção.
        - Rode as verificações com run_check enquanto trabalha (php_tests aceita filter para rodar só alguns testes). Falha em verificação é problema a resolver, mesmo que pareça não ser {$this->target->noun()}.{$integration}
        - Registre a integridade em {$this->docPath()} (crie se não existir): o que {$this->target->noun()} faz, pontos de entrada (rotas, telas, serviços), regras importantes e uma seção "Integridade" com a data desta revisão, os achados, as correções, as verificações executadas e o status. Mantenha as revisões anteriores do arquivo (acrescente a nova no topo da seção). Se alguma correção mudar o funcionamento do sistema, atualize também a documentação afetada em docs/ (por exemplo docs/superadmin.md ou docs/pendencias.md).
        - Não há git de escrita nem comandos livres: não tente commit, push, deploy, instalar pacotes ou alterar infraestrutura. Arquivos de infraestrutura, scripts do host, dependências (composer/package) e o próprio mecanismo de revisão são somente leitura; se algo ali precisar mudar, descreva no relatório.
        - Ao terminar, chame finish com status "integro". O sistema roda todas as verificações e confere o registro na documentação; se algo falhar, você recebe as falhas e continua. Use "nao_integro" só se for realmente impossível corrigir dentro do código, explicando o motivo concreto.

        Regras do projeto (CLAUDE.md):
        {$rules}
        TXT;
    }

    protected function modulePrompt(): string
    {
        $t = $this->target;
        $doc = $this->docPath();
        $existing = is_file($this->workspace->root().'/'.$doc) ? "O arquivo {$doc} já existe (revisões anteriores); leia-o primeiro." : "O arquivo {$doc} ainda não existe; crie-o.";
        $hits = $this->entryPoints();
        $date = Dates::dateTime(now());
        $guidance = $t->guidance !== '' ? "\nEscopo específico:\n".$t->guidance."\n" : '';
        $noun = $t->isIntegration() ? 'a integração' : 'o módulo';

        return <<<TXT
        Revise {$noun} "{$t->name}" ({$t->scope}). Data/hora desta revisão: {$date}.
        {$guidance}
        Pontos de partida encontrados automaticamente (onde {$noun} aparece no código; podem existir outros):
        {$hits}

        {$existing}

        Siga as instruções do sistema: entenda {$noun}, encontre e corrija os problemas, cubra com testes, rode as verificações, registre a integridade em {$doc} e conclua com finish.
        TXT;
    }

    /** Ocorrências dos termos do alvo (chave da funcionalidade, classes da integração etc.). */
    protected function entryPoints(): string
    {
        $terms = $this->target->terms;
        $args = ['git', '-c', 'safe.directory=*', 'grep', '-n', '-I', '-F', '--untracked'];
        foreach ($terms as $t) {
            $args[] = '-e';
            $args[] = $t;
        }
        $res = Process::path($this->workspace->root())->timeout(30)->run([...$args, '--', 'app', 'routes', 'resources/js', 'tests', 'config', 'database']);
        $lines = array_slice(array_filter(explode("\n", trim($res->output()))), 0, 80);

        return $lines ? implode("\n", array_map(fn ($l) => '- '.mb_strimwidth($l, 0, 220, '…'), $lines)) : '- (nenhuma ocorrência direta; procure pelo nome)';
    }

    /**
     * Ferramentas no formato da API de mensagens.
     *
     * @return list<array<string, mixed>>
     */
    protected function apiTools(): array
    {
        return array_map(fn (array $t) => [
            'name' => $t['name'],
            'description' => $t['description'],
            'inputSchema' => $t['schema'],
            'eagerInputStreaming' => true,
        ], $this->tools->definitions());
    }

    /** Pasta de estado da revisão (originais dos arquivos alterados). */
    public static function stateDir(ModuleReview $review): string
    {
        $dir = storage_path("app/reviews/{$review->id}");
        File::ensureDirectoryExists($dir);

        return $dir;
    }
}

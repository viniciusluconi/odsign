<?php

namespace App\Services\Review;

use Anthropic\Lib\Streaming\MessageAccumulator;
use App\Models\ModuleReview;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AnthropicService;
use App\Services\Ai\CodexAccount;
use App\Services\Ai\OpenAiService;
use App\Support\Dates;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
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

    public function __construct(protected AiProvider $ai, protected ReviewWorkspace $workspace, protected CheckRunner $checks) {}

    public function run(ModuleReview $review): ModuleReview
    {
        $this->review = $review;
        $target = ReviewTarget::find($review->feature_key);
        if (! $target) {
            // Item que saiu do catálogo (ou funcionalidade removida) entre o pedido e o início: encerra como erro na hora.
            if (ModuleReview::whereKey($review->getKey())->whereNull('finished_at')->update(['finished_at' => now()])) {
                $review->appendLogNow("Item não encontrado no catálogo de revisões: {$review->feature_key}.");
                $review->fill(['status' => 'error', 'summary' => 'O item revisado não existe mais no catálogo de revisões.', 'finished_at' => now(), 'heartbeat_at' => now()])->save();
            }

            return $review->refresh();
        }
        $this->target = $target;
        $this->tools = new ReviewTools($review, $this->target, $this->workspace, $this->checks);
        $this->tools->usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0, 'turns' => 0];
        $subscription = $this->ai instanceof AnthropicService && $this->ai->mode() === 'subscription';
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
        if ($this->ai instanceof CodexAccount) {
            // O Codex escolhe uma ação por passo. O executor existente valida caminhos, cancelamento e conclusão.
            $definitions = $this->tools->definitions();
            $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['tool', 'arguments'], 'properties' => [
                'tool' => ['type' => 'string', 'enum' => array_column($definitions, 'name')],
                'arguments' => ['type' => 'string', 'description' => 'Objeto JSON com os argumentos da ferramenta escolhida.'],
            ]];
            $action = $this->ai->json($this->systemPrompt()."\nEscolha a próxima ferramenta do ODSign. Esquemas: ".json_encode($definitions, JSON_THROW_ON_ERROR), json_encode($messages, JSON_THROW_ON_ERROR), $schema);
            $args = json_decode($action['arguments'], true, flags: JSON_THROW_ON_ERROR);
            $id = (string) Str::uuid();

            return ['text' => '', 'stop' => 'tool_use', 'usage' => [], 'content' => [['type' => 'tool_use', 'id' => $id, 'name' => $action['tool'], 'input' => $args]], 'tools' => [['id' => $id, 'name' => $action['tool'], 'input' => $args]]];
        }
        if ($this->ai instanceof OpenAiService) {
            $turn = $this->ai->turn($this->systemPrompt(), $messages, $this->apiTools(), 900, 64000, effort: $this->effort());
            $u = $turn['usage'];
            $turn['usage'] = ['input' => $u['input_tokens'], 'output' => $u['output_tokens'], 'cache_read' => $u['cache_read_input_tokens'], 'cache_write' => 0];

            return $turn;
        }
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

    /**
     * O esforço escolhido em Revisões de IA › Configurações vale como está; sem escolha (pedidos de antes da opção),
     * o da integração, nunca abaixo de MIN_EFFORT.
     */
    protected function effort(): string
    {
        if (isset($this->review->ai_choice['effort'])) {
            return $this->ai->effort();
        }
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
        if ($this->target->isInterface()) {
            return $this->interfacePrompt($rules);
        }
        $what = $this->target->isIntegration() ? 'uma integração externa' : 'um módulo';
        $it = $this->target->isIntegration() ? 'a integração revisada' : 'o módulo revisado';
        $integration = $this->target->isIntegration()
            ? "\n        - Integração externa: revise o código que fala com o serviço externo e todos os pontos do sistema que o usam. Nunca chame o serviço real (sem rede para APIs externas): teste com Http::fake, Storage::fake, Mail::fake ou Queue::fake. Credenciais nunca aparecem em logs, mensagens ou respostas."
            : '';

        return <<<TXT
        Você é um engenheiro sênior revisando {$what} do ODSign (plataforma de assinatura eletrônica em Laravel 13 + Inertia 3 + Vue 3/TypeScript + Tailwind 4). Trabalha direto no código local, na branch main, por meio das ferramentas disponíveis. Escreva em português do Brasil.

        Objetivo: deixar {$it} ÍNTEGRO, ou seja: sem bugs conhecidos, coerente com o restante do sistema, seguro (autorização, isolamento multi-tenant, validação de entrada, dados sensíveis), coberto por testes nos pontos críticos, com todas as verificações passando e com a integridade registrada na documentação.

        Como trabalhar:
        - Comece entendendo {$this->target->noun()}: rotas, controllers, serviços, modelos, páginas/componentes Vue, testes e documentação ligados a ele (o índice "Antes de mexer em X, leia Y" das regras abaixo diz qual documento ler). Use search e read_file; não suponha o conteúdo de um arquivo sem lê-lo.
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

    /**
     * Revisão de interface (UI/UX): mesmo mecanismo e mesmas regras de conclusão, com o olhar de design de produto e de
     * frontend. A IA não vê as telas: revisa pelo código, com a identidade visual e o design system como referência.
     */
    protected function interfacePrompt(string $rules): string
    {
        return <<<TXT
        Você é um designer de produto e engenheiro de frontend sênior revisando a interface do ODSign (plataforma de assinatura eletrônica em Laravel 13 + Inertia 3 + Vue 3/TypeScript + Tailwind 4). Trabalha direto no código local, na branch main, por meio das ferramentas disponíveis. Escreva em português do Brasil.

        Objetivo: deixar a área revisada ÍNTEGRA em UI/UX, ou seja: fiel à identidade visual v2 e ao design system (cores, tipografia, ícones, espaçamento e componentes), com os padrões que se repetem centralizados em componentes (o kit em resources/js/Components/ui e os do Superadmin em resources/js/Components/Superadmin), simples de usar (o mínimo de passos, campos e janelas; uma ação principal por área), responsiva (390 px sem rolagem lateral; 1534 × 694 sem cortes), acessível (rótulos, foco, teclado e leitores de tela), sem regressões e com todas as verificações passando.

        Como trabalhar:
        - Comece pelas referências: as regras do projeto (abaixo), docs/design-system.md e docs/identidade-visual/12-handoff-claude-code/LEIA-ME-CLAUDE-CODE.md; depois leia o kit (resources/js/Components/ui) e as telas do escopo. Você não vê as telas: confira pelo código (classes, componentes, estados e textos) e nunca suponha o conteúdo de um arquivo sem lê-lo.
        - Procure problemas reais: padrões repetidos que deveriam ser um componente, componentes do kit ignorados (markup copiado no lugar de UiBadge, UiIconAvatar, UiEmptyState, UiCard, UiDataTable, UiDropdown...), estilos fora dos tokens, ícones fora da escala, hierarquia confusa (várias ações principais, botões fora do lugar), estados que faltam (carregando, vazio, erro, desabilitado com a dica), textos fora do glossário do produto, quebras no celular e falhas de acessibilidade.
        - Corrija com mudanças seguras, no estilo do código existente: ao centralizar, troque todas as cópias e mantenha o visual das telas que já seguem o padrão; mude o layout só para corrigir uma violação clara das regras ou um problema de uso. Não mude regras de negócio, rotas, permissões, textos jurídicos nem as decisões de produto registradas no CLAUDE.md. Melhoria maior que dependa de decisão de produto vai para o relatório e para o registro, em "Para decidir", em vez de ser feita.
        - Ao mudar props, emits, slots ou um componente compartilhado, procure todos os usos (search) e ajuste-os. Rode vue_tsc, eslint e build com run_check enquanto trabalha, e php_tests quando mexer no que os testes de páginas cobrem (props do Inertia, controllers).
        - Registre a integridade em {$this->docPath()} (crie se não existir): o que a área cobre, os padrões e componentes adotados (com o caminho de cada um) e uma seção "Integridade" com a data desta revisão, os achados, as correções, as verificações executadas, o status e o que ficou "Para decidir". Mantenha as revisões anteriores do arquivo (acrescente a nova no topo da seção). Se uma correção mudar o que está documentado (ex.: docs/superadmin.md ou docs/design-system.md), atualize também esse documento.
        - Não há git de escrita nem comandos livres: não tente commit, push, deploy, instalar pacotes ou alterar infraestrutura. Arquivos de infraestrutura, scripts (inclusive o gerador de ícones), dependências e o próprio mecanismo de revisão são somente leitura; se algo ali precisar mudar, descreva no relatório.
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
        $noun = $t->noun();
        if ($t->isInterface()) {
            return <<<TXT
            Revise a interface do ODSign na área "{$t->name}" ({$t->scope}). Data/hora desta revisão: {$date}.
            {$guidance}
            Arquivos do escopo (lista automática, com o número de linhas; o escopo inclui também quem usa esses arquivos):
            {$hits}

            {$existing}

            Siga as instruções do sistema: leia as referências e as telas, encontre e corrija os problemas de UI/UX, centralize o que se repete, rode as verificações, registre a integridade em {$doc} e conclua com finish.
            TXT;
        }

        return <<<TXT
        Revise {$noun} "{$t->name}" ({$t->scope}). Data/hora desta revisão: {$date}.
        {$guidance}
        Pontos de partida encontrados automaticamente (onde {$noun} aparece no código; podem existir outros):
        {$hits}

        {$existing}

        Siga as instruções do sistema: entenda {$noun}, encontre e corrija os problemas, cubra com testes, rode as verificações, registre a integridade em {$doc} e conclua com finish.
        TXT;
    }

    /** Ocorrências dos termos do alvo (chave da funcionalidade, classes da integração etc.) ou os arquivos das pastas dele. */
    protected function entryPoints(): string
    {
        if ($this->target->paths) {
            return $this->scopeFiles();
        }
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

    /** Arquivos versionados (e novos) das pastas do alvo, com o número de linhas, do maior para o menor. */
    protected function scopeFiles(): string
    {
        $res = Process::path($this->workspace->root())->timeout(30)->run(['git', '-c', 'safe.directory=*', 'ls-files', '--cached', '--others', '--exclude-standard', '--', ...$this->target->paths]);
        $files = [];
        foreach (array_unique(array_filter(explode("\n", trim($res->output())))) as $f) {
            $path = $this->workspace->root().'/'.$f;
            $files[$f] = is_file($path) ? substr_count((string) file_get_contents($path), "\n") : 0;
        }
        if (! $files) {
            return '- (nenhum arquivo encontrado nas pastas do escopo)';
        }
        arsort($files);
        $lines = array_map(fn ($f, $n) => "- {$f} ({$n} linhas)", array_keys($files), $files);

        return implode("\n", array_slice($lines, 0, 150)).(count($lines) > 150 ? "\n- … e mais ".(count($lines) - 150).' arquivos (list_files mostra todos)' : '');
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

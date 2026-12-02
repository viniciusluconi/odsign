<?php

namespace App\Services\HelpChat;

use Anthropic\Beta\Agents\BetaManagedAgentsCustomToolInputSchema;
use Anthropic\Beta\Agents\BetaManagedAgentsCustomToolParams;
use Anthropic\Beta\Agents\BetaManagedAgentsModelConfigParams;
use Anthropic\Beta\BetaMonetaryAmount;
use Anthropic\Beta\Environments\BetaCloudConfigParams;
use Anthropic\Beta\Environments\BetaLimitedNetworkParams;
use Anthropic\Beta\Sessions\BetaManagedAgentsBudgetLimit;
use Anthropic\Beta\Sessions\Events\ManagedAgentsSystemMessageEventParams;
use Anthropic\Beta\Sessions\Events\ManagedAgentsUserCustomToolResultEventParams;
use Anthropic\Beta\Sessions\Events\ManagedAgentsUserInterruptEventParams;
use Anthropic\Beta\Sessions\Events\ManagedAgentsUserMessageEventParams;
use Anthropic\Client;
use App\Models\HelpConversation;
use App\Models\Integration;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Log;

/**
 * Agente do chat de ajuda nos Managed Agents da Anthropic (beta managed-agents-2026-04-01, posto pelo SDK).
 *
 * - Credenciais só da integração "anthropic" do Superadmin (api_key), lidas na hora; nunca no código nem em log.
 * - O agente e o ambiente são criados e atualizados por `php artisan help:agent` (sync), que guarda os ids na mesma
 *   integração (agent_id, agent_version, environment_id). Atualizar o agente cria uma versão nova; sessões abertas
 *   seguem na versão em que começaram.
 * - O agente só tem as ferramentas próprias (custom tools, HelpTools): nada de bash, arquivos ou web no contêiner. O
 *   ambiente tem a rede limitada e sem hosts.
 * - Cada conversa tem uma sessão (com teto de gasto BUDGET_CENTS); o turno acompanha o stream de eventos até o agente
 *   ficar parado (end_turn), respondendo às ferramentas, com um limite de tempo (TURN_SECONDS).
 */
class HelpAgent implements HelpAgentGateway
{
    public const MODEL = 'claude-opus-5-5';

    public const EFFORT = 'medium';

    /** Modelos que o Superadmin pode escolher (vazio: MODEL). */
    public const MODELS = ['claude-opus-5-5' => 'Claude Opus 5.5', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5', 'claude-haiku-5-5' => 'Claude Haiku 5.5'];

    public const NAME = 'ODSign — Chat de ajuda';

    /** Teto de gasto por sessão (conversa), em centavos de dólar pelo preço de tabela. */
    public const BUDGET_CENTS = 300;

    /** Tempo máximo de um turno (a fila mata o job em AnswerHelpMessage::$timeout). */
    public const TURN_SECONDS = 150;

    /** Rodadas de ferramenta por turno (proteção contra laço). */
    public const MAX_TOOL_CALLS = 25;

    public function configured(bool $preview = false): bool
    {
        $i = $this->integration();
        $c = $i?->credentials ?? [];

        return $i && ($i->active || $preview) && ($c['api_key'] ?? '') !== '' && ($c['agent_id'] ?? '') !== '' && ($c['environment_id'] ?? '') !== '';
    }

    /** @return array<string, mixed> credenciais da integração (vazio sem ela; quem usa confere configured antes) */
    public function credentials(): array
    {
        return $this->integration()?->credentials ?? [];
    }

    protected function integration(): ?Integration
    {
        try {
            return Integration::where('type', 'anthropic')->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public function client(?string $apiKey = null): Client
    {
        $key = $apiKey ?? (string) ($this->credentials()['api_key'] ?? '');
        if ($key === '') {
            throw new \RuntimeException('A integração Anthropic não tem API key.');
        }

        return new Client(apiKey: $key, requestOptions: ['timeout' => 60, 'maxRetries' => 2]);
    }

    public function startSession(HelpConversation $conversation): string
    {
        $c = $this->credentials();
        $session = $this->client()->beta->sessions->create(
            agent: (string) $c['agent_id'],
            environmentID: (string) $c['environment_id'],
            budget: BetaManagedAgentsBudgetLimit::with(maxListCost: BetaMonetaryAmount::with(amount: (string) self::BUDGET_CENTS, currency: 'USD')),
            metadata: ['conversation_id' => (string) $conversation->id, 'account_id' => (string) $conversation->account_id],
            title: 'Conversa #'.$conversation->id,
        );

        return $session->id;
    }

    public function turn(string $sessionId, array $events, callable $tool): array
    {
        $client = $this->client();
        $texts = [];
        $calls = 0;
        $deadline = microtime(true) + self::TURN_SECONDS;
        $stream = $client->beta->sessions->events->streamStream(
            $sessionId,
            requestOptions: ['transporter' => new Guzzle(['stream' => true, 'read_timeout' => 90, 'connect_timeout' => 10])],
        );
        try {
            $client->beta->sessions->events->send($sessionId, events: array_map(self::event(...), $events));
            foreach ($stream as $event) {
                if (microtime(true) > $deadline) {
                    $this->interrupt($client, $sessionId);

                    return ['texts' => $texts, 'ok' => false, 'error' => 'timeout'];
                }
                switch ($event->type) {
                    case 'agent.message':
                        $text = trim(implode("\n\n", array_map(fn ($b) => ($b->type ?? '') === 'text' ? (string) $b->text : '', $event->content ?? [])));
                        if ($text !== '') {
                            $texts[] = $text;
                        }
                        break;
                    case 'agent.custom_tool_use':
                        if (++$calls > self::MAX_TOOL_CALLS) {
                            $result = ['erro' => 'Limite de consultas desta resposta atingido. Responda com o que já sabe.'];
                        } else {
                            try {
                                $result = $tool($event->name, (array) $event->input);
                            } catch (\Throwable $e) {
                                Log::warning('Ferramenta do chat de ajuda falhou', ['tool' => $event->name, 'error' => $e->getMessage()]);
                                $result = ['erro' => 'Falha interna ao consultar. Tente outra forma ou registre o problema.'];
                            }
                        }
                        $client->beta->sessions->events->send($sessionId, events: [ManagedAgentsUserCustomToolResultEventParams::with(
                            customToolUseID: $event->id,
                            content: [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
                            isError: isset($result['erro']),
                        )]);
                        break;
                    case 'session.status_idle':
                        $reason = $event->stopReason->type ?? 'end_turn';
                        if ($reason === 'requires_action') {
                            break;
                        }

                        return ['texts' => $texts, 'ok' => $reason === 'end_turn' || $texts !== [], 'error' => $reason === 'end_turn' ? null : $reason];
                    case 'session.status_terminated':
                        return ['texts' => $texts, 'ok' => $texts !== [], 'error' => 'terminated'];
                    case 'session.error':
                        Log::warning('Sessão do chat de ajuda com erro', ['session' => $sessionId, 'type' => $event->error->type ?? null]);
                        break;
                }
            }

            return ['texts' => $texts, 'ok' => $texts !== [], 'error' => 'stream_closed'];
        } finally {
            $stream->close();
        }
    }

    /** Evento do chat (['type' => 'user.message'|'system.message', 'text' => ...]) no tipo do SDK. */
    protected static function event(array $e): ManagedAgentsUserMessageEventParams|ManagedAgentsSystemMessageEventParams
    {
        $content = [['type' => 'text', 'text' => (string) $e['text']]];

        return ($e['type'] ?? 'user.message') === 'system.message'
            ? ManagedAgentsSystemMessageEventParams::with(content: $content)
            : ManagedAgentsUserMessageEventParams::with(content: $content);
    }

    protected function interrupt(Client $client, string $sessionId): void
    {
        try {
            $client->beta->sessions->events->send($sessionId, events: [ManagedAgentsUserInterruptEventParams::with()]);
        } catch (\Throwable) {
            // A sessão volta a ficar parada sozinha.
        }
    }

    /**
     * Cria ou atualiza o ambiente e o agente com o prompt e as ferramentas de HelpAgentDefinition e guarda os ids na
     * integração. Atualizar sem mudança nenhuma não cria versão.
     *
     * @return array{agent_id: string, agent_version: int, environment_id: string, created: bool}
     */
    public function sync(): array
    {
        $integration = Integration::where('type', 'anthropic')->first();
        $c = $integration?->credentials ?? [];
        if (($c['api_key'] ?? '') === '') {
            throw new \RuntimeException('Cadastre a API key em Superadmin › Integrações › Anthropic.');
        }
        $client = $this->client((string) $c['api_key']);
        $model = BetaManagedAgentsModelConfigParams::with(id: (string) ($c['model'] ?? '') ?: self::MODEL, effort: self::EFFORT);
        $tools = array_map(fn (array $t) => BetaManagedAgentsCustomToolParams::with(
            description: $t['description'],
            inputSchema: BetaManagedAgentsCustomToolInputSchema::with(properties: $t['input_schema']['properties'], required: $t['input_schema']['required']),
            name: $t['name'],
        ), HelpTools::definitions());

        $envId = (string) ($c['environment_id'] ?? '');
        if ($envId === '') {
            $envId = $client->beta->environments->create(
                name: 'odsign-chat-de-ajuda',
                config: BetaCloudConfigParams::with(networking: BetaLimitedNetworkParams::with(allowMCPServers: false, allowPackageManagers: false, allowedHosts: [])),
            )->id;
        }

        $agentId = (string) ($c['agent_id'] ?? '');
        $created = $agentId === '';
        $agent = $created
            ? $client->beta->agents->create(model: $model, name: self::NAME, description: 'Atende quem usa o app web do ODSign: tira dúvidas, diagnostica e resolve problemas da conta.', system: HelpAgentDefinition::system(), tools: $tools, metadata: ['app' => 'odsign', 'module' => 'help_chat'])
            : $client->beta->agents->update($agentId, model: $model, name: self::NAME, system: HelpAgentDefinition::system(), tools: $tools);

        $integration->update(['credentials' => array_merge($c, ['agent_id' => $agent->id, 'agent_version' => $agent->version, 'environment_id' => $envId])]);

        return ['agent_id' => $agent->id, 'agent_version' => (int) $agent->version, 'environment_id' => $envId, 'created' => $created];
    }
}

<?php

namespace App\Services\HelpChat;

use Anthropic\Beta\BetaMonetaryAmount;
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
 * - O agente e o ambiente moram na plataforma da Anthropic (platform.claude.com › Managed Agents): prompt, modelo e a
 *   declaração das ferramentas são editados lá, e cada edição vira uma versão nova (as sessões abertas seguem na versão
 *   em que começaram). O app só guarda os ids na integração (agent_id, environment_id), abre as sessões com a versão
 *   mais recente e executa as ferramentas. O Testar da integração confere a chave, o agente, o ambiente e se as
 *   ferramentas declaradas lá são as que o app executa (HelpTools::definitions é o contrato).
 * - O agente só tem as ferramentas próprias (custom tools): nada de bash, arquivos ou web no contêiner; o ambiente tem a
 *   rede limitada e sem hosts.
 * - Cada conversa tem uma sessão (com teto de gasto BUDGET_CENTS); o turno acompanha o stream de eventos até o agente
 *   ficar parado (end_turn), respondendo às ferramentas, com um limite de tempo (TURN_SECONDS).
 */
class HelpAgent implements HelpAgentGateway
{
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
     * Confere a integração na Anthropic: a chave abre o agente e o ambiente, e as ferramentas declaradas no agente são as
     * que o app executa. Não muda nada na plataforma.
     *
     * @return array{agent: string, version: int, model: string, environment: string, missing: list<string>, extra: list<string>}
     */
    public function check(): array
    {
        $c = $this->credentials();
        foreach (['api_key' => 'a API key', 'agent_id' => 'o ID do agente', 'environment_id' => 'o ID do ambiente'] as $k => $label) {
            if (($c[$k] ?? '') === '') {
                throw new \RuntimeException("Informe {$label} e salve antes de testar.");
            }
        }
        $client = $this->client();
        $agent = $client->beta->agents->retrieve((string) $c['agent_id']);
        $env = $client->beta->environments->retrieve((string) $c['environment_id']);
        $declared = collect($agent->tools ?? [])->filter(fn ($t) => ($t->type ?? null) === 'custom')->map(fn ($t) => (string) $t->name)->values()->all();
        $expected = array_column(HelpTools::definitions(), 'name');
        $model = $agent->model;

        return [
            'agent' => $agent->name,
            'version' => (int) $agent->version,
            'model' => is_string($model) ? $model : (string) ($model->id ?? ''),
            'environment' => $env->name,
            'missing' => array_values(array_diff($expected, $declared)),
            'extra' => array_values(array_diff($declared, $expected)),
        ];
    }
}

<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use App\Models\Integration;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Acesso ao Claude. A conexão, a chave e o modelo vêm da integração "anthropic" (Superadmin › Integrações);
 * com ela desligada, cai para ANTHROPIC_* / CLAUDE_CODE_OAUTH_TOKEN do .env.
 *
 * Duas conexões, usadas conforme o "mode":
 * - api: API da Anthropic com a API key (cobrança por uso);
 * - subscription: a assinatura Claude (Pro/Max) do próprio operador, pelo Claude Code CLI instalado no
 *   servidor ({@see ClaudeCodeCli}), autenticado com o token de `claude setup-token`. Serve tudo: textos/JSON
 *   (complete/json) e a revisão de módulos, que roda o CLI com as ferramentas do servidor MCP do ODSign.
 */
class AnthropicService implements AiProvider
{
    public const DEFAULT_MODE = 'api';

    /** Conexões oferecidas na tela de integração. */
    public const MODES = [
        'api' => ['label' => 'API key', 'description' => 'API da Anthropic, cobrada por uso.'],
        'subscription' => ['label' => 'Assinatura Claude (Claude Code)', 'description' => 'Sua conta Pro ou Max, pelo Claude Code no servidor.'],
    ];

    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** Modelos oferecidos na tela de integração. */
    public const MODELS = [
        'claude-opus-5-5' => 'Claude Opus 5.5 (recomendado)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (mais rápido)',
        'claude-haiku-5-5' => 'Claude Haiku 5.5 (mais econômico)',
        'claude-fable-5-1' => 'Claude Fable 5.1 (mais capaz, mais caro)',
    ];

    public const DEFAULT_EFFORT = 'medium';

    /** Níveis de esforço (raciocínio e gasto de tokens); todos os modelos acima aceitam os cinco. */
    public const EFFORTS = [
        'low' => 'Baixo (mais rápido e econômico)',
        'medium' => 'Médio (recomendado)',
        'high' => 'Alto',
        'xhigh' => 'Muito alto',
        'max' => 'Máximo (mais lento e caro)',
    ];

    public function __construct(
        protected ?string $apiKey = null,
        protected ?string $model = null,
        protected ?string $effort = null,
        protected ?string $mode = null,
        protected ?string $oauthToken = null,
    ) {
        // Chave e token nunca têm espaços; os de uma colagem quebrada em linhas fariam a credencial ser recusada.
        $this->apiKey = self::compact($apiKey);
        $this->oauthToken = self::compact($oauthToken);
    }

    protected static function compact(?string $credential): ?string
    {
        return $credential === null ? null : ((string) preg_replace('/\s+/u', '', $credential) ?: null);
    }

    /** Instância configurada pela integração ativa (ou pelo .env). */
    public static function fromIntegration(?string $model = null, ?string $mode = null, ?string $effort = null): self
    {
        $i = Integration::active('anthropic');

        return new self(
            $i?->credential('api_key') ?: config('services.anthropic.key'),
            $model ?: $i?->credential('model') ?: config('services.anthropic.model'),
            $effort ?: $i?->credential('effort') ?: config('services.anthropic.effort'),
            $mode ?: $i?->credential('mode') ?: config('services.anthropic.mode'),
            $i?->credential('oauth_token') ?: config('services.anthropic.oauth_token'),
        );
    }

    /** Conexão escolhida: "api" ou "subscription". */
    public function mode(): string
    {
        return $this->mode && isset(self::MODES[$this->mode]) ? $this->mode : self::DEFAULT_MODE;
    }

    /** A conexão escolhida tem credencial (textos, commits, notas de versão e revisão de módulos). */
    public function configured(): bool
    {
        return $this->mode() === 'subscription' ? (bool) $this->oauthToken : (bool) $this->apiKey;
    }

    /**
     * Há API key, qualquer que seja a conexão escolhida. O assistente do WhatsApp atende clientes e só usa a API (a
     * política da Anthropic não permite atender outras pessoas pela assinatura Claude; ver ClaudeCodeCli).
     */
    public function supportConfigured(): bool
    {
        return $this->hasApiKey();
    }

    public function hasApiKey(): bool
    {
        return (bool) $this->apiKey;
    }

    public function model(): string
    {
        return $this->model && isset(self::MODELS[$this->model]) ? $this->model : self::DEFAULT_MODEL;
    }

    public function effort(): string
    {
        return $this->effort && isset(self::EFFORTS[$this->effort]) ? $this->effort : self::DEFAULT_EFFORT;
    }

    /**
     * Cliente da API (só com a API key). $timeout em segundos; $maxRetries: novas tentativas do SDK em erro passageiro
     * (conexão, 408, 409, 429, 5xx; padrão 2).
     *
     * O SDK só guarda o tempo limite (RequestOptions: "advisory only") e o transporte que ele acha sozinho
     * (Psr18ClientDiscovery: um Guzzle sem opções, sem limite total) não o aplica. Com $enforce, o transporte é um
     * Guzzle com o limite de verdade em cada tentativa (o total e, até 10 s, o da conexão) e a nova tentativa sai no
     * recuo curto do SDK (até 0,5 s na primeira), sem a espera que a API pede (retry-after), para a chamada caber no
     * tempo de quem chamou: para chamadas curtas, sem streaming (o assistente do WhatsApp). Sem $enforce, tudo como
     * sempre: as respostas longas por streaming (revisão de módulos, planos de commit) não podem ser cortadas.
     */
    public function client(int $timeout = 180, bool $enforce = false, ?int $maxRetries = null): Client
    {
        if (! $this->apiKey) {
            throw new RuntimeException('Integração com a Anthropic não configurada. Informe a API key em Integrações › Anthropic.');
        }
        $options = ['timeout' => $timeout, 'maxRetries' => $maxRetries ?? 2];
        if ($enforce) {
            $options['transporter'] = new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => min(10, $timeout)]);
            $options['middleware'] = [self::withoutRetryWait(...)];
        }

        return new Client(apiKey: $this->apiKey, requestOptions: $options);
    }

    /**
     * Middleware do modo com limite imposto: tira da resposta de erro a espera pedida pela API (retry-after e
     * retry-after-ms), que o SDK cumpriria antes da nova tentativa mesmo passando do limite.
     *
     * @param  \Closure(RequestInterface): ResponseInterface  $next
     */
    public static function withoutRetryWait(RequestInterface $request, \Closure $next): ResponseInterface
    {
        $response = $next($request);

        return $response->getStatusCode() >= 400 ? $response->withoutHeader('retry-after')->withoutHeader('retry-after-ms') : $response;
    }

    /** Cliente do Claude Code CLI (conexão pela assinatura). */
    public function cli(): ClaudeCodeCli
    {
        if (! $this->oauthToken) {
            throw new RuntimeException('Conexão pela assinatura sem token. Rode claude setup-token e cole o token em Integrações › Anthropic.');
        }

        return new ClaudeCodeCli($this->oauthToken);
    }

    /** Confere a conexão escolhida e o modelo; devolve o nome de exibição do modelo. */
    public function test(): string
    {
        if ($this->mode() === 'subscription') {
            $this->cli()->run('Responda apenas com a palavra ok.', 'Teste de conexão.', $this->model(), 'low', timeout: 120);

            return trim((string) preg_replace('/\s*\(.*\)$/', '', self::MODELS[$this->model()]));
        }

        return $this->client()->models->retrieve($this->model())->displayName;
    }

    /**
     * Uma chamada de texto simples. Usa o fallback padrão do servidor caso o modelo recuse por política
     * (em modelos sem fallback a chamada roda só no modelo pedido).
     */
    public function complete(string $system, string $prompt, int $maxTokens = 16000): string
    {
        return $this->request($system, $prompt, $maxTokens);
    }

    /**
     * Resposta estruturada: o modelo devolve JSON válido para o schema informado.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(string $system, string $prompt, array $schema, int $maxTokens = 32000): array
    {
        $data = json_decode($this->request($system, $prompt, $maxTokens, ['type' => 'json_schema', 'schema' => $schema]), true);
        if (! is_array($data)) {
            throw new RuntimeException('O modelo devolveu uma resposta em formato inesperado. Tente novamente.');
        }

        return $data;
    }

    /** @param  array<string, mixed>|null  $format */
    protected function request(string $system, string $prompt, int $maxTokens, ?array $format = null): string
    {
        if ($this->mode() === 'subscription') {
            return $this->cli()->run($system, $prompt, $this->model(), $this->effort(), $format['schema'] ?? null, $maxTokens > 16000 ? 900 : 300);
        }

        $params = [
            'maxTokens' => $maxTokens,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'model' => $this->model(),
            'system' => $system,
            'outputConfig' => ['effort' => $this->effort()] + ($format ? ['format' => $format] : []),
            'fallbacks' => 'default',
            'betas' => ['server-side-fallback-2026-07-01'],
        ];
        // Respostas longas (planos de commit, arquivos com conflito) vão por streaming para não estourar o tempo limite HTTP.
        if ($maxTokens > 16000) {
            $acc = MessageAccumulator::forBetaMessages();
            foreach ($this->client()->beta->messages->createStream(...$params) as $event) {
                $acc->accumulate($event);
            }
            $message = $acc->message();
        } else {
            $message = $this->client()->beta->messages->create(...$params);
        }

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('O modelo recusou a solicitação. Tente novamente ou faça a operação manualmente.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('A resposta do modelo ficou grande demais e foi cortada. Tente novamente ou divida as alterações.');
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        if (trim($text) === '') {
            throw new RuntimeException('O modelo não devolveu texto. Tente novamente.');
        }

        return trim($text);
    }
}

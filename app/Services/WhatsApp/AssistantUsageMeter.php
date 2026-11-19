<?php

namespace App\Services\WhatsApp;

use App\Models\AssistantUsage;
use App\Models\SupportMessage;
use App\Models\WhatsappMessage;
use App\Services\Ai\AnthropicService;
use Illuminate\Support\Facades\Log;

/**
 * Uso e custo do assistente de IA (SupportAssistant): soma o usage de todas as chamadas ao modelo de uma resposta ou
 * de um lembrete (rodadas de ferramenta e, no fallback do servidor, cada tentativa de usage.iterations com o preço do
 * próprio modelo) e grava uma linha em assistant_usages com o desfecho. Base dos números de custo do Chat e, depois,
 * do teto de gasto dos canais públicos (docs/estrategia-suporte-ia.md).
 *
 * É uma estimativa pelo preço de tabela (PRICES), não a fatura da Anthropic. Medir nunca impede a resposta: qualquer
 * erro aqui só vai para o log.
 */
class AssistantUsageMeter
{
    /**
     * Preço de tabela da Anthropic em US$ por milhão de tokens: entrada, escrita no cache de 5 min e de 1 h, leitura do
     * cache e saída (o raciocínio conta como saída). Conferido em 13/11/2026 em
     * https://platform.claude.com/docs/en/about-claude/pricing e https://claude.com/pricing. Traz os modelos da
     * integração (AnthropicService::MODELS) e os de reserva do fallback do servidor (Opus 5.5 e Fable 5.1 caem no
     * Opus 4.8 ou no Opus 5; o Sonnet 5.5, no Sonnet 5). O Haiku 5.5 paga a tabela "long" na requisição inteira quando o
     * prompt passa de LONG_PROMPT_TOKENS. Sem os adicionais de inference_geo "us" (1,1x) e do fast mode: o assistente
     * não usa nenhum dos dois.
     */
    public const PRICES = [
        'gpt-6.2-sol' => ['input' => 2.0, 'cache_write_5m' => 2.5, 'cache_write_1h' => 5.0, 'cache_read' => 0.1, 'output' => 10.0],
        'gpt-6.2-astra' => ['input' => 8.0, 'cache_write_5m' => 10.0, 'cache_write_1h' => 20.0, 'cache_read' => 0.4, 'output' => 40.0],
        'claude-opus-5-5' => ['input' => 4.0, 'cache_write_5m' => 5.0, 'cache_write_1h' => 8.0, 'cache_read' => 0.2, 'output' => 20.0],
        'claude-sonnet-5-5' => ['input' => 2.0, 'cache_write_5m' => 2.5, 'cache_write_1h' => 4.0, 'cache_read' => 0.1, 'output' => 10.0],
        'claude-haiku-5-5' => [
            'input' => 0.1, 'cache_write_5m' => 0.125, 'cache_write_1h' => 0.2, 'cache_read' => 0.01, 'output' => 0.5,
            'long' => ['input' => 0.5, 'cache_write_5m' => 0.625, 'cache_write_1h' => 1.0, 'cache_read' => 0.05, 'output' => 2.5],
        ],
        'claude-fable-5-1' => ['input' => 10.0, 'cache_write_5m' => 12.5, 'cache_write_1h' => 20.0, 'cache_read' => 0.25, 'output' => 50.0],
        'claude-opus-5' => ['input' => 5.0, 'cache_write_5m' => 6.25, 'cache_write_1h' => 10.0, 'cache_read' => 0.5, 'output' => 25.0],
        'claude-opus-4-8' => ['input' => 5.0, 'cache_write_5m' => 6.25, 'cache_write_1h' => 10.0, 'cache_read' => 0.5, 'output' => 25.0],
        'claude-sonnet-5' => ['input' => 2.0, 'cache_write_5m' => 2.5, 'cache_write_1h' => 4.0, 'cache_read' => 0.2, 'output' => 10.0],
    ];

    /** Prompt (entrada + escrita + leitura do cache) acima disto paga a tabela "long" (hoje só o Haiku 5.5 tem). */
    public const LONG_PROMPT_TOKENS = 100_000;

    /** Recusa antes de qualquer saída só é cobrada nestas categorias (cyber, general_harms ou sem categoria: não é). */
    public const BILLED_REFUSALS = ['bio', 'frontier_llm', 'reasoning_extraction'];

    /** Canal padrão (o do WhatsApp); o do app grava 'app' e o do site, 'site' (SupportConversation::CHANNELS). */
    public const CHANNEL = 'whatsapp';

    protected int $calls = 0;

    /** @var array{input: int, cache_write: int, cache_read: int, output: int} */
    protected array $tokens = ['input' => 0, 'cache_write' => 0, 'cache_read' => 0, 'output' => 0];

    protected float $cost = 0.0;

    protected ?string $model = null;

    protected bool $recorded = false;

    /**
     * @param  string  $configured  modelo da integração: o da requisição e o preço de quem não está na tabela
     * @param  string  $channel  canal da conversa (whatsapp | app | site)
     */
    public function __construct(protected string $purpose, protected ?int $conversationId, protected string $configured, protected string $channel = self::CHANNEL) {}

    /**
     * Uma chamada ao modelo, com o usage como a API devolve (input_tokens, cache_creation_input_tokens,
     * cache_read_input_tokens, cache_creation, output_tokens, iterations) mais model (quem respondeu), refusals
     * (categoria de cada bloco fallback, na ordem), stop_reason e stop_category. Null: a chamada não trouxe uso (erro
     * da API ou modelo simulado) e conta só como chamada.
     *
     * @param  array<string, mixed>|null  $usage
     */
    public function add(?array $usage): void
    {
        $this->calls++;
        if (! $usage) {
            return;
        }
        try {
            foreach (self::parts($usage, $this->configured) as $part) {
                $this->tokens['input'] += $part['input'];
                $this->tokens['cache_write'] += $part['write_5m'] + $part['write_1h'];
                $this->tokens['cache_read'] += $part['read'];
                $this->tokens['output'] += $part['output'];
                if (empty($usage['subscription'])) {
                    $this->cost += self::partCost($part, $this->configured);
                }
            }
            if (is_string($usage['model'] ?? null) && $usage['model'] !== '') {
                $this->model = $usage['model'];
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao medir o uso do assistente de IA', ['conversation_id' => $this->conversationId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Grava a linha da resposta ou do lembrete (uma vez, e só se o modelo foi chamado). $message: a mensagem enviada
     * com o texto da IA (outcome sent; no app, a SupportMessage). Nunca lança.
     */
    public function record(string $outcome, WhatsappMessage|SupportMessage|null $message = null): ?AssistantUsage
    {
        if ($this->recorded || $this->calls === 0) {
            return null;
        }
        $this->recorded = true;
        $max = fn (int $n) => max(0, min(4_294_967_295, $n));
        try {
            return AssistantUsage::create([
                'conversation_id' => $this->conversationId,
                'channel' => $this->channel,
                'purpose' => $this->purpose,
                'model' => mb_substr($this->model ?? $this->configured, 0, 60),
                'calls' => min(65_535, $this->calls),
                'input_tokens' => $max($this->tokens['input']),
                'cache_write_tokens' => $max($this->tokens['cache_write']),
                'cache_read_tokens' => $max($this->tokens['cache_read']),
                'output_tokens' => $max($this->tokens['output']),
                'cost_usd' => round($this->cost, 6),
                'outcome' => $outcome,
                'whatsapp_message_id' => $message instanceof WhatsappMessage ? $message->id : null,
                'support_message_id' => $message instanceof SupportMessage ? $message->id : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao gravar o uso do assistente de IA', ['conversation_id' => $this->conversationId, 'outcome' => $outcome, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Tentativas de uma chamada: cada entrada de usage.iterations (no fallback do servidor, a que recusou e a que
     * serviu, cada uma com o próprio modelo; a compactação fica fora do usage) ou, sem iterations, o usage de cima.
     * Todas menos a última foram recusadas (o fallback veio depois delas), e a última também quando a resposta acabou
     * em recusa. billed false: recusa antes de qualquer saída numa categoria que a Anthropic não cobra.
     *
     * @param  array<string, mixed>  $usage
     * @return list<array{model: string, input: int, write_5m: int, write_1h: int, read: int, output: int, billed: bool}>
     */
    public static function parts(array $usage, string $default = AnthropicService::DEFAULT_MODEL): array
    {
        $model = is_string($usage['model'] ?? null) && $usage['model'] !== '' ? $usage['model'] : $default;
        $iterations = array_values(array_filter(is_array($usage['iterations'] ?? null) ? $usage['iterations'] : [], fn ($it) => is_array($it) && ($it['type'] ?? null) !== 'compaction'));
        $refusals = array_values(is_array($usage['refusals'] ?? null) ? $usage['refusals'] : []);
        $entries = $iterations ?: [['model' => $model] + $usage];
        $last = count($entries) - 1;
        $parts = [];
        foreach ($entries as $i => $e) {
            $write = max(0, (int) ($e['cache_creation_input_tokens'] ?? 0));
            $write1h = max(0, min($write, (int) ($e['cache_creation']['ephemeral_1h_input_tokens'] ?? 0)));
            $output = max(0, (int) ($e['output_tokens'] ?? 0));
            $refused = $i < $last || ($usage['stop_reason'] ?? null) === 'refusal';
            $category = $i < $last ? ($refusals[$i] ?? null) : ($usage['stop_category'] ?? null);
            $parts[] = [
                // Tentativa sem modelo informado é a do modelo pedido (o da integração).
                'model' => is_string($e['model'] ?? null) && $e['model'] !== '' ? $e['model'] : $default,
                'input' => max(0, (int) ($e['input_tokens'] ?? 0)),
                'write_5m' => $write - $write1h,
                'write_1h' => $write1h,
                'read' => max(0, (int) ($e['cache_read_input_tokens'] ?? 0)),
                'output' => $output,
                'billed' => ! ($refused && $output === 0 && ! in_array($category, self::BILLED_REFUSALS, true)),
            ];
        }

        return $parts;
    }

    /**
     * Custo estimado de uma chamada pelo preço de tabela, em US$.
     *
     * @param  array<string, mixed>  $usage  como em add()
     */
    public static function cost(array $usage, string $default = AnthropicService::DEFAULT_MODEL): float
    {
        return array_sum(array_map(fn (array $p) => self::partCost($p, $default), self::parts($usage, $default)));
    }

    /** @param  array{model: string, input: int, write_5m: int, write_1h: int, read: int, output: int, billed: bool}  $p */
    protected static function partCost(array $p, string $default): float
    {
        if (! $p['billed']) {
            return 0.0;
        }
        $price = self::price($p['model'], $default, $p['input'] + $p['write_5m'] + $p['write_1h'] + $p['read']);

        return ($p['input'] * $price['input'] + $p['write_5m'] * $price['cache_write_5m'] + $p['write_1h'] * $price['cache_write_1h']
            + $p['read'] * $price['cache_read'] + $p['output'] * $price['output']) / 1_000_000;
    }

    /**
     * Preço de tabela de um modelo (US$ por milhão de tokens); modelo fora da tabela usa o $default (o da integração).
     * $prompt: tamanho do prompt da requisição, para a tabela "long".
     *
     * @return array{input: float, cache_write_5m: float, cache_write_1h: float, cache_read: float, output: float}
     */
    public static function price(string $model, string $default = AnthropicService::DEFAULT_MODEL, int $prompt = 0): array
    {
        $table = self::PRICES[self::known($model) ?? self::known($default) ?? AnthropicService::DEFAULT_MODEL];
        if (str_starts_with(self::known($model) ?? self::known($default) ?? '', 'gpt-') && $prompt > 272000) {
            $table['input'] *= 2;
            $table['cache_read'] *= 2;
            $table['output'] *= 1.5;
        }
        if (isset($table['long']) && $prompt > self::LONG_PROMPT_TOKENS) {
            return $table['long'];
        }
        unset($table['long']);

        return $table;
    }

    /** O modelo na tabela: o id exato ou a versão com data (claude-opus-5-5-20261201 é o claude-opus-5-5). */
    protected static function known(string $model): ?string
    {
        if (isset(self::PRICES[$model])) {
            return $model;
        }
        $match = null;
        foreach (array_keys(self::PRICES) as $key) {
            if (str_starts_with($model, $key.'-') && strlen($key) > strlen((string) $match)) {
                $match = $key;
            }
        }

        return $match;
    }

    /**
     * Números de custo dos últimos $days dias para o Chat: o custo estimado de todas as linhas (lembretes, respostas
     * descartadas e falhas também gastam tokens), as respostas enviadas pela IA (com os lembretes), a média por
     * resposta enviada e por atendimento encerrado ($closed, de WhatsAppChat::stats), em dólar no formato brasileiro.
     *
     * @return array{total: int, responses: int, cost: float, cost_label: string, per_response: string|null, per_closed: string|null}
     */
    public static function summary(int $days = 30, int $closed = 0, ?string $channel = self::CHANNEL): array
    {
        try {
            $rows = fn () => AssistantUsage::when($channel, fn ($q) => $q->where('channel', $channel))->where('created_at', '>=', now()->subDays($days));
            $cost = (float) $rows()->sum('cost_usd');
            $total = $rows()->count();
            $sent = $rows()->where('outcome', 'sent')->count();
        } catch (\Throwable $e) {
            Log::warning('Falha ao somar o uso do assistente de IA', ['error' => $e->getMessage()]);
            [$cost, $total, $sent] = [0.0, 0, 0];
        }

        return [
            'total' => $total,
            'responses' => $sent,
            'cost' => round($cost, 6),
            'cost_label' => self::usd($cost),
            'per_response' => $sent ? self::usd($cost / $sent) : null,
            'per_closed' => $total && $closed > 0 ? self::usd($cost / $closed) : null,
        ];
    }

    /** US$ 1,23 (formato brasileiro); acima de zero e abaixo de meio centavo, "menos de US$ 0,01". */
    public static function usd(float $value): string
    {
        return $value > 0 && $value < 0.005 ? 'menos de US$ 0,01' : 'US$ '.number_format($value, 2, ',', '.');
    }
}

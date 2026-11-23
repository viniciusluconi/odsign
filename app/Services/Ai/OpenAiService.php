<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiService implements AiProvider
{
    public const MODELS = ['gpt-6.2-sol', 'gpt-6.2-astra'];

    /** Níveis de esforço (reasoning.effort) oferecidos; os mesmos da integração e da assinatura Codex. */
    public const EFFORTS = [
        'low' => 'Baixo (mais rápido e econômico)',
        'medium' => 'Médio',
        'high' => 'Alto',
    ];

    public function __construct(#[\SensitiveParameter] private array $settings, private ?ChatGptGrant $grant = null) {}

    public function model(): string
    {
        return $this->settings['model'] ?? self::MODELS[0];
    }

    public function effort(): string
    {
        return $this->settings['effort'] ?? 'medium';
    }

    private function subscription(): bool
    {
        return $this->grant !== null;
    }

    public function configured(): bool
    {
        return $this->subscription() ? $this->grant->connected($this->settings['client_id'] ?? '') : filled($this->settings['api_key'] ?? null);
    }

    public function supportConfigured(): bool
    {
        return ! $this->subscription() && $this->configured();
    }

    public function complete(string $system, string $prompt, int $maxTokens = 16000): string
    {
        $r = $this->turn($system, [['role' => 'user', 'content' => $prompt]], [], 180, $maxTokens);
        if ($r['text'] === '' || $r['stop'] !== 'end_turn') {
            throw new RuntimeException('A OpenAI não concluiu a resposta de texto.');
        }

        return $r['text'];
    }

    public function json(string $system, string $prompt, array $schema, int $maxTokens = 32000): array
    {
        $r = $this->turn($system, [['role' => 'user', 'content' => $prompt]], [], 180, $maxTokens, $schema);
        if ($r['stop'] !== 'end_turn' || ! is_array($value = json_decode($r['text'], true))) {
            throw new RuntimeException('A OpenAI não concluiu a resposta estruturada.');
        }

        return $value;
    }

    private static function failure(?string $code, int $status): RuntimeException
    {
        return new RuntimeException(match ($code) {
            'subscription_sharing_usage_limit_exceeded' => 'Limite da assinatura atingido. Consulte Configurações › Uso no ChatGPT antes de tentar novamente.',
            'subscription_sharing_usage_unavailable' => 'A consulta de uso está temporariamente indisponível. Tente mais tarde.',
            'subscription_sharing_user_not_eligible' => 'A conta ou o workspace não está habilitado para usar o plano neste aplicativo.',
            default => $status === 401 ? 'Autorização recusada. Verifique a conexão em Integrações › OpenAI.' : 'A OpenAI não concluiu a chamada (HTTP '.$status.'). Confira a conexão e o modelo.',
        });
    }

    private function readStream(Response $res): array
    {
        $stream = $res->resource();
        try {
            $data = [];
            while (($line = fgets($stream)) !== false) {
                $line = rtrim($line, "\r\n");
                if (str_starts_with($line, 'data:')) {
                    $data[] = substr($line, 5);
                } elseif ($line === '' && $data) {
                    $event = json_decode(implode("\n", $data), true);
                    $data = [];
                    if (in_array($event['type'] ?? '', ['response.completed', 'response.incomplete'], true)) {
                        return $event['response'];
                    }
                    if (in_array($event['type'] ?? '', ['response.failed', 'error'], true)) {
                        throw self::failure($event['response']['error']['code'] ?? $event['error']['code'] ?? $event['code'] ?? null, $res->status());
                    }
                }
            }
        } finally {
            fclose($stream);
        }
        throw new RuntimeException('O fluxo de resposta foi interrompido. Tente novamente.');
    }

    public function turn(string $system, array $messages, array $tools, int $timeout, int $maxTokens, ?array $schema = null, ?string $effort = null): array
    {
        $input = [['role' => 'developer', 'content' => $system]];
        foreach ($messages as $m) {
            if (is_string($m['content'])) {
                $input[] = $m;

                continue;
            }
            foreach ($m['content'] as $item) {
                if (($item['type'] ?? '') === 'tool_result') {
                    $result = $item['content'];
                    $input[] = ['type' => 'function_call_output', 'call_id' => $item['toolUseID'], 'output' => is_string($result) ? $result : json_encode($result, JSON_THROW_ON_ERROR)];
                } else {
                    $input[] = $item;
                }
            }
        }
        $payload = ['model' => $this->model(), 'input' => $input, 'store' => false, 'include' => ['reasoning.encrypted_content'], 'reasoning' => ['effort' => $effort ?? $this->effort()], 'max_output_tokens' => $maxTokens];
        if ($tools) {
            $payload['tools'] = array_map(static function ($tool) {
                $schema = $tool['inputSchema'];
                $schema['properties'] = (object) ($schema['properties'] ?? []);
                $strict = ($tool['strict'] ?? false) && ! array_diff(array_keys((array) $schema['properties']), $schema['required'] ?? []);

                return ['type' => 'function', 'name' => $tool['name'], 'description' => $tool['description'], 'parameters' => $schema, 'strict' => $strict];
            }, $tools);
        }
        if ($schema !== null) {
            $payload['text'] = ['format' => ['type' => 'json_schema', 'name' => 'result', 'schema' => $schema, 'strict' => true]];
        }
        $plan = $this->subscription();
        $token = $plan ? $this->grant->token($this->settings['client_id'] ?? '') : ($this->settings['api_key'] ?? '');
        if (! filled($token)) {
            throw new RuntimeException('Configure a conexão em Integrações › OpenAI.');
        }
        if ($plan) {
            unset($payload['max_output_tokens']);
        }
        $res = Http::withToken($token)->withoutRedirecting()->connectTimeout(min(6, $timeout))->timeout($timeout)
            ->withOptions(['stream' => $plan, 'read_timeout' => $timeout])
            ->post(ChatGptGrant::RESOURCE.'/responses', $payload + ['stream' => $plan]);
        if (! $res->successful()) {
            throw self::failure($res->json('error.code'), $res->status());
        }
        $response = $plan ? $this->readStream($res) : $res->json();
        if (! in_array($response['status'] ?? null, ['completed', 'incomplete'], true)) {
            throw new RuntimeException('A OpenAI não devolveu uma resposta concluída.');
        }
        $stop = $response['status'] === 'incomplete' ? 'max_tokens' : 'end_turn';
        $calls = [];
        $text = '';
        foreach ($response['output'] as $item) {
            if ($item['type'] === 'function_call' && $stop !== 'max_tokens') {
                if (! in_array($item['name'], array_column($tools, 'name'), true)) {
                    throw new RuntimeException('A OpenAI solicitou uma ferramenta indisponível.');
                }
                $args = json_decode($item['arguments'], true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($args) || ! str_starts_with(ltrim($item['arguments']), '{')) {
                    throw new RuntimeException('A OpenAI retornou argumentos inválidos para a ferramenta.');
                }
                $calls[] = ['id' => $item['call_id'], 'name' => $item['name'], 'input' => $args];
            }
            foreach ($item['content'] ?? [] as $part) {
                if ($part['type'] === 'output_text') {
                    $text .= $part['text'];
                } elseif ($part['type'] === 'refusal') {
                    $stop = 'refusal';
                }
            }
        }
        $u = $response['usage'] ?? [];
        $cached = (int) ($u['input_tokens_details']['cached_tokens'] ?? 0);
        $usage = ['input_tokens' => max(0, ($u['input_tokens'] ?? 0) - $cached), 'output_tokens' => (int) ($u['output_tokens'] ?? 0), 'cache_read_input_tokens' => $cached, 'model' => $response['model'] ?? $this->model(), 'subscription' => $plan];

        return ['text' => trim($text), 'content' => $stop === 'max_tokens' ? array_values(array_filter($response['output'], static fn ($item) => $item['type'] !== 'function_call')) : $response['output'], 'tools' => $stop === 'refusal' ? [] : $calls, 'usage' => $usage, 'stop' => $stop];
    }
}

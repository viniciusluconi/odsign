<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Messages\Message;
use Illuminate\Support\Sleep;

/**
 * Leitura pela API da Anthropic (SDK oficial anthropic-ai/sdk): o PDF vai como bloco de documento (o Claude lê o texto e
 * a imagem das páginas, então o escaneado funciona sem OCR à parte) e a resposta vem na saída estruturada, no esquema
 * pedido. O mesmo caminho atende o texto curto que não lê documento (TextWriter). A chave vem da integração (Superadmin › Integrações › Anthropic), lida na hora; nunca vai para o log.
 */
class AnthropicReader implements DocumentReader, TextWriter
{
    /** Tempo mínimo para valer a pena pedir a leitura de novo, em segundos. */
    protected const RETRY_SECONDS = 20;

    public function read(string $apiKey, string $model, string $system, string $pdf, string $instruction, array $schema, int $timeout): array
    {
        return $this->ask($apiKey, $model, (string) config('ai.effort', 'medium'), $system, [
            ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($pdf)]],
            ['type' => 'text', 'text' => $instruction],
        ], $schema, $timeout);
    }

    public function write(string $apiKey, string $model, string $effort, string $system, string $content, array $schema, int $timeout): array
    {
        return $this->ask($apiKey, $model, $effort, $system, [['type' => 'text', 'text' => $content]], $schema, $timeout)['data'];
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @param  array<string, mixed>  $schema
     * @return array{data: array<string, mixed>, model: string, input_tokens: int, output_tokens: int}
     */
    protected function ask(string $apiKey, string $model, string $effort, string $system, array $content, array $schema, int $timeout): array
    {
        if ($apiKey === '') {
            throw new AiReadingFailed('Chave da API da Anthropic não configurada.');
        }
        try {
            $message = $this->withinTime($apiKey, $timeout, fn (Client $client) => $client->messages->create(
                maxTokens: 16000,
                model: $model,
                system: $system,
                messages: [['role' => 'user', 'content' => $content]],
                outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            ));
        } catch (\Throwable $e) {
            throw new AiReadingFailed(self::describe($e), previous: $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new AiReadingFailed('A IA recusou este pedido.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new AiReadingFailed('A resposta da IA passou do tamanho máximo.');
        }
        $text = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text = $block->text;
                break;
            }
        }
        $data = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($data)) {
            throw new AiReadingFailed('A resposta da IA não veio no formato pedido.');
        }

        return ['data' => $data, 'model' => $message->model, 'input_tokens' => $message->usage->inputTokens, 'output_tokens' => $message->usage->outputTokens];
    }

    /** Botão Testar de Superadmin › Integrações: confere a chave e se o modelo existe para ela (sem ler documento). */
    public function test(string $apiKey, string $model): string
    {
        if ($apiKey === '') {
            throw new \RuntimeException('Informe e salve a chave da API antes de testar.');
        }
        try {
            $info = $this->client($apiKey, 20)->models->retrieve($model);
        } catch (\Throwable $e) {
            throw new \RuntimeException(self::describe($e), previous: $e);
        }

        return 'Chave aceita. Modelo '.($info->displayName ?? $model)." ({$model}) disponível.";
    }

    /**
     * A leitura inteira cabe em `$timeout` segundos: enquanto ela espera, os convites dos outros clientes esperam na mesma fila.
     * A falha que vem logo (API sobrecarregada, conexão recusada) ganha uma segunda tentativa, só com o tempo que sobrou.
     *
     * @param  \Closure(Client): Message  $ask
     */
    protected function withinTime(string $apiKey, int $timeout, \Closure $ask): Message
    {
        $until = microtime(true) + $timeout;
        try {
            return $ask($this->client($apiKey, $timeout));
        } catch (InternalServerException|APIConnectionException $e) {
            $left = $until - microtime(true) - 1;
            if ($left < self::RETRY_SECONDS) {
                throw $e;
            }
            Sleep::for(1)->second();

            return $ask($this->client($apiKey, $left));
        }
    }

    /** Sem as novas tentativas do SDK: cada uma recomeça o tempo inteiro, também depois de uma espera que se esgotou. */
    protected function client(string $apiKey, float $timeout): Client
    {
        return new Client(apiKey: $apiKey, requestOptions: ['timeout' => $timeout, 'maxRetries' => 0]);
    }

    /** Erro da API em português, sem a chave nem nada do documento. */
    public static function describe(\Throwable $e): string
    {
        return match (true) {
            $e instanceof AuthenticationException => 'A Anthropic recusou a chave da API (confira a chave na integração).',
            $e instanceof PermissionDeniedException => 'A chave da API não tem permissão para este modelo.',
            $e instanceof NotFoundException => 'Modelo não encontrado na Anthropic (confira o ID do modelo).',
            $e instanceof RateLimitException => 'Limite de uso da API da Anthropic atingido. Tente de novo em instantes.',
            $e instanceof BadRequestException => 'A Anthropic recusou o pedido: '.mb_substr($e->getMessage(), 0, 200),
            $e instanceof APIStatusException => 'A API da Anthropic respondeu com erro (HTTP '.$e->status.').',
            $e instanceof APIConnectionException => 'Sem resposta da API da Anthropic (tempo esgotado ou falha de conexão).',
            default => 'Falha no pedido à IA: '.class_basename($e),
        };
    }
}

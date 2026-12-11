<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;

/**
 * Leitura pela API da Anthropic (SDK oficial anthropic-ai/sdk): o PDF vai como bloco de documento (o Claude lê o texto e
 * a imagem das páginas, então o escaneado funciona sem OCR à parte) e a resposta vem na saída estruturada, no esquema
 * pedido. A chave vem da integração (Superadmin › Integrações › Anthropic), lida na hora; nunca vai para o log.
 */
class AnthropicReader implements DocumentReader
{
    public function read(string $apiKey, string $model, string $system, string $pdf, string $instruction, array $schema, int $timeout): array
    {
        if ($apiKey === '') {
            throw new AiReadingFailed('Chave da API da Anthropic não configurada.');
        }
        try {
            $message = $this->client($apiKey, $timeout)->messages->create(
                maxTokens: 16000,
                model: $model,
                system: $system,
                messages: [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($pdf)]],
                        ['type' => 'text', 'text' => $instruction],
                    ],
                ]],
                outputConfig: ['effort' => (string) config('ai.effort', 'medium'), 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            );
        } catch (\Throwable $e) {
            throw new AiReadingFailed(self::describe($e), previous: $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new AiReadingFailed('A IA recusou a leitura deste documento.');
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

    protected function client(string $apiKey, int $timeout): Client
    {
        return new Client(apiKey: $apiKey, requestOptions: ['timeout' => (float) $timeout, 'maxRetries' => 1]);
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
            default => 'Falha na leitura pela IA: '.class_basename($e),
        };
    }
}

<?php

namespace App\Services\Ai;

/**
 * Quem lê o PDF e devolve o JSON no esquema pedido (AnthropicReader na produção; os testes trocam por um falso).
 */
interface DocumentReader
{
    /**
     * @param  array<string, mixed>  $schema  esquema JSON da resposta (saída estruturada)
     * @return array{data: array<string, mixed>, model: string, input_tokens: int, output_tokens: int}
     *
     * @throws AiReadingFailed
     */
    public function read(string $apiKey, string $model, string $system, string $pdf, string $instruction, array $schema, int $timeout): array;
}

<?php

namespace App\Services\Ai;

/** Quem escreve um texto curto no esquema pedido, sem ler documento (AnthropicReader na produção; os testes trocam por um falso). */
interface TextWriter
{
    /**
     * @param  array<string, mixed>  $schema  esquema JSON da resposta (saída estruturada)
     * @return array<string, mixed>
     *
     * @throws AiReadingFailed
     */
    public function write(string $apiKey, string $model, string $effort, string $system, string $content, array $schema, int $timeout): array;
}

<?php

namespace App\Services\Ai;

interface AiProvider
{
    public function model(): string;

    public function effort(): string;

    public function configured(): bool;

    public function supportConfigured(): bool;

    public function complete(string $system, string $prompt, int $maxTokens = 16000): string;

    public function json(string $system, string $prompt, array $schema, int $maxTokens = 32000): array;
}

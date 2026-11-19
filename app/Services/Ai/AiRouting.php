<?php

namespace App\Services\Ai;

use App\Models\Integration;
use App\Models\Setting;

final class AiRouting
{
    public const KEY = 'ai.workloads';

    public static function models(string $connection): array
    {
        return match ($connection) {
            'openai_api', 'codex' => array_combine(OpenAiService::MODELS, OpenAiService::MODELS),
            'anthropic_api', 'claude' => AnthropicService::MODELS,
            default => [],
        };
    }

    public static function saved(): array
    {
        return json_decode(Setting::get(self::KEY, '{}'), true) ?? [];
    }

    public static function defaults(): array
    {
        $ai = app(AiProvider::class);
        $api = $ai instanceof OpenAiService ? 'openai_api' : 'anthropic_api';
        $review = $ai instanceof AnthropicService && $ai->mode() === 'subscription' ? 'claude' : $api;

        return ['reviews' => ['connection' => $review, 'model' => $ai->model()], 'support' => ['connection' => $api, 'model' => $ai->model()]];
    }

    public static function resolve(?array $choice, ?int $user, AiProvider $fallback): AiProvider
    {
        if (! $choice) {
            return $fallback;
        }

        return match ($choice['connection']) {
            'codex' => new CodexAccount($user ?? 0, ['model' => $choice['model']]),
            'openai_api' => new OpenAiService(array_replace(Integration::active('openai')?->credentials ?? [], ['model' => $choice['model']])),
            'anthropic_api', 'claude' => AnthropicService::fromIntegration($choice['model'], $choice['connection'] === 'claude' ? 'subscription' : 'api'),
        };
    }

    public static function support(): AiProvider
    {
        return self::resolve(self::saved()['support'] ?? null, null, app(AiProvider::class));
    }
}

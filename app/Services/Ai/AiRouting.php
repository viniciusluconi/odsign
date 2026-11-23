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

    /** Esforço padrão das revisões (o mínimo de antes, quando não havia escolha). */
    public const REVIEW_EFFORT = 'high';

    /** Rótulos do esforço nas revisões (o recomendado aqui é o Alto, não o Médio da integração). */
    private const REVIEW_EFFORT_LABELS = [
        'low' => 'Baixo (mais rápido, menos cuidadoso)',
        'medium' => 'Médio',
        'high' => 'Alto (recomendado)',
        'xhigh' => 'Muito alto',
        'max' => 'Máximo (mais lento e caro)',
    ];

    /** Níveis de esforço (raciocínio) que cada conexão aceita, com os rótulos das revisões. */
    public static function efforts(string $connection): array
    {
        $levels = match ($connection) {
            'openai_api', 'codex' => OpenAiService::EFFORTS,
            'anthropic_api', 'claude' => AnthropicService::EFFORTS,
            default => [],
        };

        return array_intersect_key(self::REVIEW_EFFORT_LABELS, $levels);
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

        return ['reviews' => ['connection' => $review, 'model' => $ai->model(), 'effort' => self::REVIEW_EFFORT], 'support' => ['connection' => $api, 'model' => $ai->model()]];
    }

    /** O que a tela mostra: o salvo por cima do padrão (revisões salvas antes do esforço ficam com o padrão). */
    public static function current(): array
    {
        return array_replace_recursive(self::defaults(), self::saved());
    }

    public static function resolve(?array $choice, ?int $user, AiProvider $fallback): AiProvider
    {
        if (! $choice) {
            return $fallback;
        }

        // Sem esforço na escolha (atendimento, ou pedidos de antes da opção), vale o da integração.
        $effort = isset($choice['effort']) && isset(self::efforts($choice['connection'])[$choice['effort']]) ? ['effort' => $choice['effort']] : [];

        return match ($choice['connection']) {
            'codex' => new CodexAccount($user ?? 0, ['model' => $choice['model']] + $effort),
            'openai_api' => new OpenAiService(array_replace(Integration::active('openai')?->credentials ?? [], ['model' => $choice['model']] + $effort)),
            'anthropic_api', 'claude' => AnthropicService::fromIntegration($choice['model'], $choice['connection'] === 'claude' ? 'subscription' : 'api', $effort['effort'] ?? null),
        };
    }

    /**
     * Ações de Git e versão (commit, push, pull e textos da versão) de quem pede: a conexão e o modelo escolhidos para
     * as revisões, com o esforço da integração. No Codex, a assinatura dessa pessoa. Sem nada salvo, a integração (de
     * onde vem o padrão que a tela mostra), como nas revisões.
     */
    public static function operator(int $user): AiProvider
    {
        $choice = self::saved()['reviews'] ?? null;
        if (! $choice) {
            return app(AiProvider::class);
        }
        if ($choice['connection'] === 'codex') {
            return CodexAccount::forOperator($user, $choice['model']);
        }

        return self::resolve(['connection' => $choice['connection'], 'model' => $choice['model']], $user, app(AiProvider::class));
    }

    public static function support(): AiProvider
    {
        return self::resolve(self::saved()['support'] ?? null, null, app(AiProvider::class));
    }
}

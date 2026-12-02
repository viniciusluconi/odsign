<?php

namespace App\Support;

use App\Models\User;
use App\Services\FeatureManager;

/**
 * Módulos do Superadmin usados fora das rotas (painel Hoje, busca global): o Atendimento usa o módulo próprio
 * (`superadmin.support`) quando ele existe no catálogo e, até lá, o de Integrações, como a rota do Atendimento. Chave fora
 * do catálogo não bloqueia (FeatureManager::enabled), por isso a conferência do catálogo antes de usar a nova.
 */
final class SuperadminModules
{
    public static function supportKey(): string
    {
        return collect(FeatureManager::CATALOG)->contains('key', 'superadmin.support') ? 'superadmin.support' : 'superadmin.integrations';
    }

    public static function canSupport(?User $user): bool
    {
        return (bool) $user?->is_superadmin && feature(self::supportKey(), $user);
    }

    /** Algum dos módulos (ex.: o seletor de conta vale para Contas, Usuários e Cobranças). */
    public static function any(?User $user, string ...$modules): bool
    {
        return (bool) $user?->is_superadmin && collect($modules)->contains(fn ($m) => feature('superadmin.'.$m, $user));
    }

    /**
     * Superadmin completo: todos os módulos do catálogo ligados para a pessoa. O painel do app do iPhone (API
     * /api/app/superadmin) é só para ele (02/12/2026).
     */
    public static function full(?User $user): bool
    {
        if (! $user?->is_superadmin) {
            return false;
        }

        return collect(FeatureManager::CATALOG)->where('area', 'superadmin')->every(fn ($m) => feature($m['key'], $user));
    }
}

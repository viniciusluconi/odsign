<?php

namespace App\Support;

use App\Models\User;

/**
 * Módulos do Superadmin usados fora das rotas (busca global).
 */
final class SuperadminModules
{
    /** Algum dos módulos (ex.: o seletor de conta vale para Contas, Usuários e Cobranças). */
    public static function any(?User $user, string ...$modules): bool
    {
        return (bool) $user?->is_superadmin && collect($modules)->contains(fn ($m) => feature('superadmin.'.$m, $user));
    }
}

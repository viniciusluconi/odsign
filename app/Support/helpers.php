<?php

use App\Models\User;
use App\Services\FeatureManager;

if (! function_exists('feature')) {
    /** Verifica se a funcionalidade está ligada para o usuário (padrão: usuário autenticado). */
    function feature(string $key, ?User $user = null): bool
    {
        return app(FeatureManager::class)->enabled($key, $user);
    }
}

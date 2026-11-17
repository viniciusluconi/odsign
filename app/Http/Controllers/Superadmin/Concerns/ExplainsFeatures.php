<?php

namespace App\Http\Controllers\Superadmin\Concerns;

use App\Models\Account;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;

/**
 * Funcionalidades do app de uma conta ou de uma pessoa com o "por que este valor": o ajuste próprio (Herdar, Ligar,
 * Desligar), o valor efetivo e o nível que decidiu (FeatureManager::explain: pessoa, conta, plano, padrão global ou a
 * dependência de outra), para a tela mostrar onde mudar.
 */
trait ExplainsFeatures
{
    /** @return list<array{key: string, name: string, override: bool|null, effective: bool, level: string, base: bool, requires: string|null}> */
    protected function featureRows(Account|User $subject, FeatureManager $fm): array
    {
        $scope = $subject instanceof User ? 'user' : 'account';
        $overrides = FeatureOverride::where('scope', $scope)->where('scope_id', $subject->getKey())->pluck('enabled', 'feature_key');

        return Feature::where('area', 'app')->orderBy('name')->get()->map(function (Feature $f) use ($subject, $fm, $overrides) {
            $why = $fm->explain($f->key, $subject);

            return [
                'key' => $f->key, 'name' => $f->name,
                'override' => isset($overrides[$f->key]) ? (bool) $overrides[$f->key] : null,
                'effective' => $why['enabled'], 'level' => $why['level'], 'base' => $why['base'], 'requires' => $why['requires'] ?? null,
            ];
        })->values()->all();
    }
}

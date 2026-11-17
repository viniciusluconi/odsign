<?php

namespace App\Http\Controllers\Superadmin\Concerns;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;

/**
 * Ajustes de funcionalidade por conta ou por usuário (Ligar, Desligar, Herdar) gravados sem o registro genérico do modelo
 * e com uma linha só no log de atividades, no alvo (a conta ou a pessoa), com o que mudou: o ajuste fica na linha do
 * tempo de quem ele afeta, e "Herdar" (que apaga o ajuste) também aparece.
 */
trait AppliesFeatureOverrides
{
    /** Texto de cada escolha no log. */
    public const OVERRIDE_LABELS = ['on' => 'ligada', 'off' => 'desligada', 'inherit' => 'herda'];

    /**
     * @param  array<string, string>  $values  chave => on | off | inherit
     * @return array<string, string> só o que mudou
     */
    protected function applyOverrides(Account|User $target, array $values, FeatureManager $fm): array
    {
        $scope = $target instanceof User ? 'user' : 'account';
        $current = FeatureOverride::where('scope', $scope)->where('scope_id', $target->getKey())->pluck('enabled', 'feature_key');
        $changed = [];
        foreach ($values as $key => $value) {
            $before = isset($current[$key]) ? ($current[$key] ? 'on' : 'off') : 'inherit';
            if ($before === $value) {
                continue;
            }
            FeatureOverride::withoutEvents(function () use ($scope, $target, $key, $value) {
                $where = ['feature_key' => $key, 'scope' => $scope, 'scope_id' => $target->getKey()];
                $value === 'inherit'
                    ? FeatureOverride::where($where)->delete()
                    : FeatureOverride::updateOrCreate($where, ['enabled' => $value === 'on']);
            });
            $changed[$key] = $value;
        }
        if ($changed) {
            $fm->flush();
            $summary = collect($changed)->map(fn ($v, $k) => "{$k}: ".self::OVERRIDE_LABELS[$v])->implode(', ');
            ActivityLog::record('feature_override', $target, array_map(fn ($v) => self::OVERRIDE_LABELS[$v], $changed), mb_strimwidth(($target->name ?? '#'.$target->getKey()).' · '.$summary, 0, 250, '…'));
        }

        return $changed;
    }

    /** Valor vindo da tela (on/off/inherit, booleano ou nulo) como on | off | inherit. */
    protected static function overrideValue(mixed $value): string
    {
        if ($value === null || $value === 'inherit' || $value === '') {
            return 'inherit';
        }
        if ($value === 'on' || $value === 'off') {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'on' : 'off';
    }
}

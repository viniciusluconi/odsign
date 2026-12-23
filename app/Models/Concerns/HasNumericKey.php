<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Chave numérica no endereço: outro texto no lugar do número (ou um número que não cabe nela) é "não encontrado", como nos
 * modelos com UUID. Sem isto, o PostgreSQL recusa a consulta e a resposta vira erro 500.
 */
trait HasNumericKey
{
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        if (($field ?? $this->getRouteKeyName()) === $this->getKeyName() && ! preg_match('/^\d{1,18}$/', (string) $value)) {
            throw (new ModelNotFoundException)->setModel(static::class, [$value]);
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }
}

<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Trava, até o fim da transação, uma linha para a qual outras tabelas apontam (conta, usuário, envelope). No PostgreSQL, a trava comum
 * (FOR UPDATE) espera também quem só está gravando um registro ligado a ela: enviar um envelope ficava parado enquanto um colega
 * copiava um modelo. Esta espera só por outra igual, que é o que interessa.
 */
class RowLock
{
    /**
     * @template T of Builder
     *
     * @param  T  $query
     * @return T
     */
    public static function on(Builder $query): Builder
    {
        return $query->lock($query->getConnection()->getDriverName() === 'pgsql' ? 'for no key update' : true);
    }
}

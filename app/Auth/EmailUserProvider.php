<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * O provedor Eloquent do Laravel, com o e-mail procurado em minúsculas e sem espaços (como é gravado em
 * App\Models\User): vale para o login com senha, o link de nova senha e o app do celular.
 */
class EmailUserProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        if (is_string($credentials['email'] ?? null)) {
            $credentials['email'] = mb_strtolower(trim($credentials['email']));
        }

        return parent::retrieveByCredentials($credentials);
    }
}

<?php

namespace App\Http\Middleware;

use App\Support\Text;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Todo texto que chega (tela, API e apps) entra com o acento junto da letra (Text::nfc): nome colado do Mac ou de um PDF pode vir
 * com ele separado. A senha fica como foi digitada.
 */
class ComposeAccents extends TransformsRequest
{
    protected function transform($key, $value)
    {
        return is_string($value) && ! str_contains((string) $key, 'password') && ! mb_check_encoding($value, 'ASCII') ? Text::nfc($value) : $value;
    }
}

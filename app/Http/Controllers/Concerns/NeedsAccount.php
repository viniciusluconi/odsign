<?php

namespace App\Http\Controllers\Concerns;

use Closure;
use Illuminate\Http\Request;

/**
 * Telas de envelopes, documentos, pastas e relatórios: tudo nelas é de uma conta. Quem não tem conta (ex.: Superadmin da
 * plataforma) não tem tenant para separar as contas, então não passa daqui. Usar com HasMiddleware.
 */
trait NeedsAccount
{
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless($request->user()?->account_id, 403, 'Os envelopes pertencem a uma conta.');

            return $next($request);
        }];
    }
}

<?php

namespace App\Http\Middleware;

use App\Support\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Enquanto não houver Superadmin, toda navegação vai para /instalar. */
class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('instalar', 'instalar/*', 'up', 'assinar/*', 'webhooks/*', 'build/*') && ! Installation::done()) {
            return redirect('/instalar');
        }

        return $next($request);
    }
}

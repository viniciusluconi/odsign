<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless(feature($key), 403, 'Funcionalidade não disponível no seu plano.');

        return $next($request);
    }
}

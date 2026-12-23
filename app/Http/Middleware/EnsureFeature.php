<?php

namespace App\Http\Middleware;

use App\Support\PlanLocked;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        if (! feature($key)) {
            throw new PlanLocked($request->user(), $key);
        }

        return $next($request);
    }
}

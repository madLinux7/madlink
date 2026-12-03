<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireStatefulSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            return $next($request);
        }

        $routeMiddleware = $request->route()->gatherMiddleware() ?? [];
        $requiresSanctumAuthentication = in_array('auth:sanctum', $routeMiddleware, true);

        if ($requiresSanctumAuthentication && $request->user('sanctum') === null) {
            return $next($request);
        }

        abort(419, 'A stateful dashboard session is required.');
    }
}

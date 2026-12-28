<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RefuseApiTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->apiToken() !== null, 403, 'API tokens cannot use this function.');

        return $next($request);
    }
}

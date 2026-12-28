<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sanctum would let a dashboard session win over a bearer token. Without cookies, Origin and Referer the
 * request can only be authenticated by the token, so rules for tokens cannot be avoided with a session.
 */
class PreferApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() !== null) {
            $request->cookies->replace();
            foreach (['Cookie', 'Origin', 'Referer'] as $header) {
                $request->headers->remove($header);
            }
        }

        return $next($request);
    }
}

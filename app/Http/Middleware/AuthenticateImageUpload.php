<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs in the API token a one-time upload address was created with, as long as the token is still valid. */
class AuthenticateImageUpload
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->hasValidRelativeSignature(), 403, 'This upload address is invalid or has expired. Request a new one.');

        $token = ApiToken::query()->find($request->query('token'));
        $user = $token?->tokenable;
        abort_unless(
            $user instanceof User && ! $token->expires_at?->isPast(),
            401,
            'The API token behind this upload address is no longer valid.',
        );

        $user->withAccessToken($token);
        $request->setUserResolver(static fn (): User => $user);
        Auth::setUser($user);

        return $next($request);
    }
}

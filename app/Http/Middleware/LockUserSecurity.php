<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserSecurityLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LockUserSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        return app(UserSecurityLock::class)->run(
            $user->id,
            function (User $fresh) use ($request, $next): Response {
                $request->setUserResolver(fn (): User => $fresh);
                $response = $next($request);
                $user = auth()->user();
                if ($user !== null && $user->id === $fresh->id) {
                    $user->setRawAttributes($fresh->getAttributes(), true);
                }

                return $response;
            },
            $user->authentication_version,
        );
    }
}

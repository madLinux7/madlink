<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserSecurityLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LockAccountSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->route('account');

        return app(UserSecurityLock::class)->run(
            $account?->id,
            function (User $fresh) use ($request, $next): Response {
                $request->route()->setParameter('account', $fresh);

                return $next($request);
            },
            $account?->authentication_version,
            false,
        );
    }
}

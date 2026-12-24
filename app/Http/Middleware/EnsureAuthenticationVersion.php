<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAuthenticationVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if (! $request->hasSession()) {
            abort_unless($user->hasActiveAccount(), 401, 'Authentication state is no longer valid.');

            return $next($request);
        }

        $lastActivityAt = $request->session()->get('authentication.last_activity_at');
        $inactivityLimit = now()->subMinutes(config('session.lifetime'));

        if (\is_int($lastActivityAt) && $lastActivityAt < $inactivityLimit->getTimestamp()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(401, 'Session expired due to inactivity.');
        }

        $sessionVersion = $request->session()->get('authentication_version');

        if (! $user->hasActiveAccount() || $sessionVersion !== null && $sessionVersion !== $user->authentication_version) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(401, 'Authentication state is no longer valid.');
        }

        if ($sessionVersion === null) {
            $request->session()->put('authentication_version', $user->authentication_version);
        }

        $request->session()->put('authentication.last_activity_at', now()->getTimestamp());

        return $next($request);
    }
}

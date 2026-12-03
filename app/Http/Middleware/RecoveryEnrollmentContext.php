<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserSecurityLock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RecoveryEnrollmentContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('recovery_enrollment_id');
        $context = is_string($id) ? DB::table('recovery_enrollments')->where('id', $id)->first() : null;
        $expectedVersion = $request->session()->get('recovery_enrollment_version');
        abort_unless(is_int($expectedVersion), 401, 'Recovery setup expired.');
        abort_if($context === null, 401, 'Recovery setup expired.');

        return app(UserSecurityLock::class)->run(
            $context?->user_id,
            function (User $user) use ($id, $request, $next): Response {
                $fresh = DB::table('recovery_enrollments')->where('id', $id)->first();
                abort_unless(
                    $fresh !== null
                    && now()->lt($fresh->expires_at)
                    && $fresh->authentication_version === $user->authentication_version,
                    401,
                    'Recovery setup expired.',
                );
                $request->setUserResolver(fn (): User => $user);
                $response = $next($request);
                if (DB::table('recovery_enrollments')->where('id', $id)->update([
                    'authentication_version' => $user->authentication_version,
                ])) {
                    $request->session()->put('recovery_enrollment_version', $user->authentication_version);
                }

                return $response;
            },
            $request->is('api/v1/auth/recovery/finish') ? null : $expectedVersion,
        );
    }
}

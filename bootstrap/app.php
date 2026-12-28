<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureAuthenticationVersion;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\PreferApiToken;
use App\Http\Middleware\RefuseApiTokens;
use App\Http\Middleware\RequireStatefulSession;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            require base_path('routes/dashboard.php');

            // Cookieless public page routes — no session/CSRF/cookie middleware
            // so anonymous page visitors receive no Set-Cookie header.
            Route::middleware('public')
                ->group(base_path('routes/public.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The app is only reachable through the bundled Caddy service in production.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Container and proxy probes must keep passing while the app is in maintenance mode.
        $middleware->preventRequestsDuringMaintenance(except: ['api/v1/health']);
        $middleware->statefulApi();
        $middleware->redirectGuestsTo(
            fn (Request $request): ?string => $request->is('preview/*')
                ? null
                : config('dashboard.path').'/login',
        );
        $middleware->api(prepend: [
            ForceJsonResponse::class,
            PreferApiToken::class,
        ]);
        $middleware->web(append: [
            SecurityHeaders::class,
        ]);
        $middleware->alias([
            'auth.version' => EnsureAuthenticationVersion::class,
        ]);
        $middleware->prependToPriorityList(
            before: [ThrottleRequests::class, ThrottleRequestsWithRedis::class],
            prepend: RequireStatefulSession::class,
        );
        // A token gets its own refusal instead of the notice about a missing session.
        $middleware->prependToPriorityList(before: RequireStatefulSession::class, prepend: RefuseApiTokens::class);

        // Cookieless middleware group for public page routes. Omits StartSession,
        // VerifyCsrfToken, and ShareErrorsFromSession so no Set-Cookie header is
        // sent to anonymous page visitors (privacy: "no cookies on public pages").
        $middleware->group('public', [
            SecurityHeaders::class.':public',
            SubstituteBindings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'data' => null,
                    'message' => 'Unauthenticated.',
                    'errors' => null,
                ], 401);
            }

            if ($request->is('preview/*')) {
                return response('Forbidden.', 403);
            }
        });

        $exceptions->render(function (UniqueConstraintViolationException $e, Request $request) {
            if ($request->is('api/*') && (str_contains($e->getMessage(), 'users.email') || str_contains($e->getMessage(), 'users_email_unique') || str_contains($e->getMessage(), 'users_normalized_email_unique'))) {
                return response()->json(['data' => null, 'message' => 'This email address is already registered.', 'errors' => ['email' => ['This email address is already registered.']]], 422);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'data' => null,
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'data' => null,
                    'message' => 'Forbidden.',
                    'errors' => null,
                ], 403);
            }

            if ($request->is('preview/*')) {
                return response('Forbidden.', 403);
            }
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') && in_array($e->getStatusCode(), [401, 403, 404, 409, 419, 429], true)) {
                return response()->json([
                    'data' => null,
                    'message' => $e->getMessage() ?: match ($e->getStatusCode()) {
                        401 => 'Unauthenticated.',
                        403 => 'Forbidden.',
                        404 => 'Not found.',
                        409 => 'Conflict.',
                        429 => 'Too many requests.',
                        default => 'Session expired.',
                    },
                    'errors' => null,
                ], $e->getStatusCode());
            }
        });
    })->create();

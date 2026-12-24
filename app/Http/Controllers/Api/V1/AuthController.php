<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConfirmationMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\TwoFactorCodeRequest;
use App\Http\Resources\UserResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\EmailAddress;
use App\Services\SecurityAuditService;
use App\Services\TwoFactorService;
use App\Services\UserSecurityLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * Hash compared for unknown addresses and accounts without a password, so every
     * failed attempt costs one hash check. Built once per worker with the configured
     * hashing cost; recomputing it per request would make unknown addresses slower.
     */
    private static ?string $placeholderHash = null;

    /**
     * Every failure after input validation returns the same response, so an attempt
     * reveals nothing about whether the address belongs to an account or its state.
     * The minimum duration covers work that only known accounts cause, like auditing.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419, 'A stateful dashboard session is required.');

        return new Timebox()->call(fn (): JsonResponse => $this->attemptPasswordLogin($request), 500_000);
    }

    private function attemptPasswordLogin(LoginRequest $request): JsonResponse
    {
        $password = $request->validated('password');
        // Prepared before the lookup, so a cold worker's first hash costs every address the same.
        $placeholderHash = self::$placeholderHash ??= Hash::make(Str::random(40));
        $user = User::query()->where('email', EmailAddress::normalize($request->validated('email')))->first();
        $passwordHash = $user->password ?? $placeholderHash;

        if (! Hash::check($password, $passwordHash) || $user?->password === null) {
            if ($user !== null) {
                $this->audit->record('login.failed', null, $user, ['method' => ConfirmationMethod::Password->value]);
            }

            return $this->failedLogin();
        }

        if (! $user->hasActiveAccount()) {
            $this->audit->record('login.failed', null, $user, ['reason' => 'inactive']);

            return $this->failedLogin();
        }

        try {
            return app(UserSecurityLock::class)->run(
                $user->id,
                fn (User $fresh): JsonResponse => Hash::check($password, $fresh->password)
                    ? $this->completePasswordLogin($request, $fresh)
                    : $this->failedLogin(),
                $user->authentication_version,
            );
        } catch (ModelNotFoundException) {
            return $this->failedLogin();
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 401) {
                throw $exception;
            }

            return $this->failedLogin();
        }
    }

    private function failedLogin(): JsonResponse
    {
        return $this->error('Invalid credentials.', 422, ['email' => ['The provided credentials are incorrect.']]);
    }

    private function completePasswordLogin(LoginRequest $request, User $user): JsonResponse
    {
        if ($user->two_factor_confirmed_at !== null) {
            $request->session()->put(['login.id' => $user->id, 'login.version' => $user->authentication_version]);

            return $this->success(['requires_two_factor' => true], 'Two-factor authentication required.');
        }

        $this->authenticate($request, $user, ConfirmationMethod::Password);

        return $this->success([
            'requires_two_factor' => false,
            'user' => new UserResource($user),
        ], 'Authenticated.');
    }

    public function twoFactorChallenge(TwoFactorCodeRequest $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419, 'A stateful dashboard session is required.');

        $userId = $request->session()->get('login.id');
        $user = \is_string($userId) ? User::query()->find($userId) : null;

        if (
            $user === null
            || ! $user->hasActiveAccount()
            || $user->two_factor_confirmed_at === null
            || $request->session()->get('login.version') !== $user->authentication_version
        ) {
            return $this->error('Authentication challenge expired.', 422);
        }

        return app(UserSecurityLock::class)->run(
            $user->id,
            fn (User $fresh): JsonResponse => $this->completeChallenge($request, $fresh),
            $request->session()->get('login.version'),
        );
    }

    private function completeChallenge(TwoFactorCodeRequest $request, User $user): JsonResponse
    {
        $code = $request->validated('code');
        $method = ConfirmationMethod::Totp;

        $valid = $this->twoFactor->verifyTotp($user, $code);
        if (! $valid) {
            $valid = $this->twoFactor->consumeRecoveryCode($user, $code);
            $method = ConfirmationMethod::RecoveryCode;
        }

        if (! $valid) {
            $this->audit->record('login.failed', null, $user, ['method' => 'two_factor']);

            return $this->error('The authentication code is invalid.', 422);
        }

        $request->session()->forget('login.id');
        $this->authenticate($request, $user, $method);

        return $this->success([
            'requires_two_factor' => false,
            'user' => new UserResource($user),
        ], 'Authenticated.');
    }

    public function logout(Request $request): JsonResponse
    {
        abort_unless($request->hasSession(), 419, 'A stateful dashboard session is required.');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->success(null, 'Logged out.');
    }

    private function authenticate(
        Request $request,
        User $user,
        ConfirmationMethod $method,
    ): void {
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put([
            'authentication_version' => $user->authentication_version,
            'authentication.last_activity_at' => now()->getTimestamp(),
        ]);

        $this->audit->record('login.succeeded', $user, $user, ['method' => $method->value]);
    }
}

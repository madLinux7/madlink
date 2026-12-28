<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TwoFactorCodeRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdateUserIdentityRequest;
use App\Http\Resources\UserResource;
use App\Http\Traits\ApiResponse;
use App\Services\AuthenticationStateService;
use App\Services\SecurityAuditService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UserSecurityController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AuthenticationStateService $authenticationState,
        private readonly TwoFactorService $twoFactor,
        private readonly SecurityAuditService $audit,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->success([
            'user' => new UserResource($user),
            'passkeys' => $user
                ->passkeys()
                ->latest()
                ->get(['id', 'name', 'created_at', 'last_used_at']),
        ]);
    }

    public function updateIdentity(UpdateUserIdentityRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->safe()->only(['name', 'email']));
        $this->authenticationState->rotate($user, $request, keepTokens: ! $user->wasChanged('email'));
        $this->audit->record('identity.updated', $user, $user, ['fields' => ['name', 'email']]);

        return $this->success(new UserResource($user->fresh()), 'Identity updated.');
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update(['password' => $request->validated('password')]);
        $this->authenticationState->rotate($user, $request);
        $this->audit->record('password.updated', $user, $user);

        return $this->success(null, 'Password updated.');
    }

    public function beginTotp(Request $request): JsonResponse
    {
        $user = $request->user();
        $enrollment = $this->twoFactor->beginEnrollment($user);
        $this->authenticationState->rotate($user, $request);
        $this->audit->record('totp.enrollment_started', $user, $user);

        return $this->success($enrollment, 'Two-factor enrollment started.');
    }

    public function confirmTotp(TwoFactorCodeRequest $request): JsonResponse
    {
        $user = $request->user();
        $codes = $this->twoFactor->confirmEnrollment($user, $request->validated('code'));
        $this->authenticationState->rotate($user, $request);
        $this->audit->record('totp.enabled', $user, $user);

        return $this->success(['recovery_codes' => $codes], 'Two-factor authentication enabled.');
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $request->user();
        $codes = $this->twoFactor->regenerateRecoveryCodes($user);
        $this->authenticationState->rotate($user, $request);
        $this->audit->record('totp.recovery_codes_regenerated', $user, $user);

        return $this->success(['recovery_codes' => $codes], 'Recovery codes regenerated.');
    }

    public function disableTotp(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->twoFactor->disable($user);
        $this->authenticationState->rotate($user, $request);
        $this->audit->record('totp.disabled', $user, $user);

        return $this->success(null, 'Two-factor authentication disabled.');
    }
}

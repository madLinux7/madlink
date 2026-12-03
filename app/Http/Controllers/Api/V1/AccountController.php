<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountPermissionsUpdateRequest;
use App\Http\Requests\AccountStoreRequest;
use App\Http\Requests\AccountUpdateRequest;
use App\Http\Resources\AccountResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuthenticationStateService;
use App\Services\SecurityAuditService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AccountController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountService $accounts,
        private readonly AuthenticationStateService $authenticationState,
        private readonly TwoFactorService $twoFactor,
        private readonly SecurityAuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $accounts = User::query()
            ->with(['pageAccesses', 'globalPermissions'])
            ->withCount('passkeys')
            ->latest()
            ->get();

        return $this->success(AccountResource::collection($accounts));
    }

    public function store(AccountStoreRequest $request): JsonResponse
    {
        $account = $this->accounts->create($request->user(), $request->validated());

        return $this->created(new AccountResource($account));
    }

    public function show(Request $request, User $account): JsonResponse
    {
        Gate::authorize('view', $account);

        return $this->success(new AccountResource(
            $account->load('pageAccesses')->loadCount('passkeys'),
        ));
    }

    public function update(AccountUpdateRequest $request, User $account): JsonResponse
    {
        $account = $this->accounts->update(
            $request->user(),
            $account,
            $request->validated(),
            $request,
        );

        return $this->success(new AccountResource($account->loadCount('passkeys')));
    }

    public function updatePermissions(AccountPermissionsUpdateRequest $request, User $account): JsonResponse
    {
        $account = $this->accounts->updatePermissions(
            $request->user(),
            $account,
            $request->validated(),
        );

        return $this->success(new AccountResource($account->loadCount('passkeys')));
    }

    public function destroy(Request $request, User $account): JsonResponse
    {
        Gate::authorize('delete', $account);
        $this->accounts->delete($request->user(), $account);

        return $this->success(null, 'Account deleted.');
    }

    public function resetTotp(Request $request, User $account): JsonResponse
    {
        Gate::authorize('update', $account);
        $this->twoFactor->disable($account);
        $this->authenticationState->rotate($account);
        $this->audit->record('account.totp_reset', $request->user(), $account);

        return $this->success(null, 'Two-factor authentication reset.');
    }

    public function clearPasskeys(Request $request, User $account): JsonResponse
    {
        Gate::authorize('update', $account);
        $account->passkeys()->delete();
        $this->authenticationState->rotate($account);
        $this->audit->record('account.passkeys_cleared', $request->user(), $account);

        return $this->success(null, 'Passkeys cleared.');
    }
}

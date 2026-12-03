<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountLimitsUpdateRequest;
use App\Http\Resources\AccountQuotaResource;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Services\AccountQuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AccountQuotaController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountQuotaService $quotas,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return $this->success(new AccountQuotaResource($this->quotas->snapshot($request->user())));
    }

    public function limits(Request $request, User $account): JsonResponse
    {
        Gate::authorize('viewLimits', $account);

        return $this->success(new AccountQuotaResource($this->quotas->snapshot($account)));
    }

    public function update(AccountLimitsUpdateRequest $request, User $account): JsonResponse
    {
        return $this->success(new AccountQuotaResource($this->quotas->updateLimits(
            $account,
            $request->validated('limits'),
        )));
    }
}

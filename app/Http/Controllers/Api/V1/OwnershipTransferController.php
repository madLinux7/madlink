<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OwnershipTransferRequest;
use App\Http\Resources\AccountDeletionPreviewResource;
use App\Http\Resources\AccountResource;
use App\Http\Resources\OwnershipPreviewResource;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AccountQuotaService;
use App\Services\OwnershipTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class OwnershipTransferController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly OwnershipTransferService $transfers,
    ) {}

    public function preview(OwnershipTransferRequest $request, Page $page): JsonResponse
    {
        return $this->success(new OwnershipPreviewResource($this->transfers->preview(
            $request->user(),
            $page,
            $request->validated('owner_user_id'),
        )));
    }

    public function transfer(OwnershipTransferRequest $request, Page $page): JsonResponse
    {
        $this->transfers->transfer(
            $request->user(),
            $page,
            $request->validated('owner_user_id'),
            $request->validated('confirmation'),
        );

        return $this->success(null, 'Page transferred.');
    }

    public function membership(OwnershipTransferRequest $request, User $account): JsonResponse
    {
        return $this->success(new AccountResource($this->transfers->moveEmployee(
            $request->user(),
            $account,
            $request->validated('owner_user_id'),
        )));
    }

    public function deletionPreview(
        User $account,
        AccountDeletionService $deletions,
        AccountQuotaService $quotas,
    ): JsonResponse {
        Gate::authorize('delete', $account);

        return $this->success(new AccountDeletionPreviewResource($quotas->transaction($account->accountOwnerId(), fn (): array => $deletions->preview(
            $account,
        ))));
    }
}

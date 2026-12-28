<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PageAccessUpdateRequest;
use App\Http\Resources\PageAccessResource;
use App\Http\Traits\ApiResponse;
use App\Models\Page;
use App\Models\PageAccess;
use App\Models\User;
use App\Services\AccountService;
use App\Services\ApiTokenService;
use App\Services\AuthenticationStateService;
use App\Services\RightsDelegationService;
use App\Services\SecurityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class PageAccessController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AccountService $accounts,
        private readonly AuthenticationStateService $authenticationState,
        private readonly SecurityAuditService $audit,
        private readonly ApiTokenService $tokens,
        private readonly RightsDelegationService $delegation,
    ) {}

    public function update(
        PageAccessUpdateRequest $request,
        User $account,
        Page $page,
    ): JsonResponse {
        $access = DB::transaction(function () use ($request, $account, $page): ?PageAccess {
            $this->accounts->ensurePageGrantsBelongToAccount($account, [['page_id' => $page->id]]);
            $stored = $account->pageAccesses()->whereBelongsTo($page)->get()->keyBy('page_id');
            [$attributes] = $this->delegation->pageAccess(
                $request->user(),
                [['page_id' => $page->id, ...$request->validated()]],
                $stored,
            );
            $attributes['media'] ??= $stored->first()?->media->value ?? 'none';

            if ($this->accounts->accessIsEmpty($attributes)) {
                $account->pageAccesses()->whereBelongsTo($page)->delete();
                $this->tokens->removeLostPages($account);
                $this->accounts->deactivateWhenNoEffectiveCapability($account);

                return null;
            }

            $access = PageAccess::query()->updateOrCreate(
                ['user_id' => $account->id, 'page_id' => $page->id],
                $attributes,
            );
            $this->accounts->deactivateWhenNoEffectiveCapability($account);

            return $access;
        });

        $this->authenticationState->rotate($account, keepTokens: true);

        $this->audit->record('page_access.updated', $request->user(), $account, [
            'page_id' => $page->id,
            'assigned' => $access !== null,
        ]);

        return $this->success($access === null ? null : new PageAccessResource($access), 'Page access updated.');
    }
}

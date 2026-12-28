<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountRole;
use App\Enums\QuotaType;
use App\Models\Media;
use App\Models\MediaUsage;
use App\Models\Page;
use App\Models\PageContentSaveOperation;
use App\Models\TemporaryAsset;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class OwnershipTransferService
{
    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly AuthenticationStateService $authenticationState,
        private readonly SecurityAuditService $audit,
        private readonly AccountService $accounts,
        private readonly ApiTokenService $tokens,
    ) {}

    /** @return array<string, mixed> */
    public function preview(User $actor, Page $page, string $targetId): array
    {
        abort_unless($actor->administersInstance(), 403);

        return $this->quotas->transactionForUsers([$page->owner_user_id, $targetId], fn (): array => $this->snapshot(
            $page,
            $targetId,
        ));
    }

    /** @return array<string, mixed> */
    public function transfer(User $actor, Page $page, string $targetId, string $confirmation): array
    {
        abort_unless($actor->administersInstance(), 403);

        return $this->quotas->transactionForUsers([$page->owner_user_id, $targetId], function () use (
            $actor,
            $page,
            $targetId,
            $confirmation,
        ): array {
            $state = $this->snapshot($page, $targetId);
            abort_unless(
                hash_equals($state['confirmation'], $confirmation),
                409,
                'Transfer preview changed. Preview again.',
            );
            if (! $state['allowed']) {
                throw ValidationException::withMessages(['transfer' => [
                    'Resolve shared media, drafts and target quotas before transferring.',
                ]]);
            }

            $page = Page::withoutGlobalScopes()->findOrFail($page->id);
            $mediaIds = array_column($state['media'], 'id');
            Media::query()->whereIn('id', $mediaIds)->update(['account_owner_id' => $targetId]);
            // Expired references remain safe cleanup records, without an obsolete page context.
            TemporaryAsset::query()
                ->whereIn('media_id', $mediaIds)
                ->where('expires_at', '<=', now())
                ->update(['account_owner_id' => $targetId, 'page_id' => null]);
            TemporaryAsset::query()
                ->where('page_id', $page->id)
                ->where('expires_at', '<=', now())
                ->update(['page_id' => null]);
            TemporaryAsset::query()->where('page_id', $page->id)->update(['account_owner_id' => $targetId]);
            $page->accessGrants()->delete();
            PageContentSaveOperation::query()->where('page_id', $page->id)->delete();
            foreach (['profile', 'design', 'links', 'support', 'legal'] as $domain) {
                $page->{$domain.'_revision'}++;
            }
            $page->owner_user_id = $targetId;
            $page->save();
            $this->tokens->removeTransferredPage($page);
            $this->audit->record('page.owner_changed', $actor, null, [
                'page_id' => $page->id,
                'source_owner_id' => $state['source']['id'],
                'target_owner_id' => $targetId,
            ]);

            return $state;
        });
    }

    public function moveEmployee(User $actor, User $employee, string $targetId): User
    {
        abort_unless($actor->administersInstance(), 403);

        return $this->quotas->transactionForUsers([
            $employee->id,
            $employee->accountOwnerId(),
            $targetId,
        ], function () use ($actor, $employee, $targetId): User {
            $employee = User::query()->findOrFail($employee->id);
            $target = $this->owner($targetId);
            abort_unless($employee->role === AccountRole::Employee, 422, 'Only employees can change accounts.');
            if ($employee->account_owner_id === $targetId) {
                return $employee;
            }
            $this->quotas->assertGrowth($target, QuotaType::Employees, 1);
            $sourceId = $employee->account_owner_id;
            $employee->pageAccesses()->delete();
            User::query()
                ->whereKey($employee->id)
                ->update(['account_owner_id' => $targetId, 'last_visited_page_id' => null]);
            $employee->refresh();
            $this->accounts->deactivateWhenNoEffectiveCapability($employee);
            $this->authenticationState->rotate($employee);
            $this->audit->record('account.membership_changed', $actor, $employee, [
                'source_owner_id' => $sourceId,
                'target_owner_id' => $targetId,
            ]);

            return $employee->fresh()->load('pageAccesses')->loadCount('passkeys');
        });
    }

    /** @return array<string, mixed> */
    private function snapshot(Page $routePage, string $targetId): array
    {
        $page = Page::withoutGlobalScopes()->findOrFail($routePage->id);
        abort_unless($page->owner_user_id === $routePage->owner_user_id, 409, 'Ownership changed. Preview again.');
        $source = $this->owner($page->owner_user_id);
        $target = $this->owner($targetId);
        if ($source->is($target)) {
            throw ValidationException::withMessages(['owner_user_id' => [
                'Choose a different owner for the transfer.',
            ]]);
        }
        $assets = TemporaryAsset::query()
            ->where('page_id', $page->id)
            ->where('expires_at', '>', now())
            ->orderBy('id')
            ->get();
        $mediaIds = MediaUsage::query()
            ->where('page_id', $page->id)
            ->pluck('media_id')
            ->merge($assets->pluck('media_id')->filter())
            ->unique();
        $media = [];
        $blocked = false;
        $files = Media::query()->whereIn('id', $mediaIds)->with(['usages', 'reservations'])->orderBy('id')->get();
        $allPageIds = $files
            ->flatMap(fn (Media $file) => $file->usages->pluck('page_id')->merge($file->reservations->pluck('page_id')))
            ->filter()
            ->unique();
        $affectedPages = Page::withoutGlobalScopes()
            ->whereIn('id', $allPageIds)
            ->orderBy('id')
            ->get(['id', 'slug', 'title']);
        foreach ($files as $file) {
            $otherUsages = $file->usages->where('page_id', '!=', $page->id);
            $otherDrafts = $file->reservations->filter(
                fn (TemporaryAsset $asset): bool => $asset->expires_at->isFuture() && $asset->page_id !== $page->id,
            );
            $blockingIds = $otherUsages->pluck('page_id')->merge($otherDrafts->pluck('page_id')->filter())->unique();
            $blocked =
                $blocked
                || $otherUsages->isNotEmpty()
                || $otherDrafts->isNotEmpty()
                || $file->pending_deletion_at !== null
                || $file->account_owner_id !== $source->id;
            $media[] = [
                'id' => $file->id,
                'name' => $file->display_name,
                'bytes' => $file->bytes,
                'blocking_pages' => $affectedPages->whereIn('id', $blockingIds)->values()->toArray(),
                'blocking_drafts' => $otherDrafts
                    ->map(fn (TemporaryAsset $asset): array => ['id' => $asset->id, 'page_id' => $asset->page_id])
                    ->values()
                    ->all(),
                'unavailable' => $file->pending_deletion_at !== null || $file->account_owner_id !== $source->id,
            ];
        }
        $growth = [
            'pages' => 1,
            'links' => $page->links()->count(),
            'storage_bytes' => array_sum(array_column($media, 'bytes')) + $assets->sum('reserved_bytes'),
        ];
        $quotas = $this->quotas->forOwner($target)['quotas'];
        $exceeded = [];
        foreach ($growth as $key => $increase) {
            if (
                ! (
                    $increase > 0
                    && $quotas[$key]['limit'] !== null
                    && ($quotas[$key]['usage'] + $increase) > $quotas[$key]['limit']
                )
            ) {
                continue;
            }

            $exceeded[] = $key;
        }
        $state = [
            'page' => ['id' => $page->id, 'slug' => $page->slug, 'title' => $page->title],
            'source' => ['id' => $source->id, 'name' => $source->name],
            'target' => ['id' => $target->id, 'name' => $target->name],
            'grants' => $page->accessGrants()->with('user:id,name')->orderBy('id')->get()->toArray(),
            'media' => $media,
            'drafts' => $assets->map(fn (TemporaryAsset $asset): array => [
                'id' => $asset->id,
                'bytes' => $asset->reserved_bytes,
            ])->all(),
            'growth' => $growth,
            'quotas' => $quotas,
            'exceeded' => $exceeded,
            'allowed' => ! $blocked && $exceeded === [],
        ];
        $state['confirmation'] = hash('sha256', json_encode([$state, $page->getAttributes()], JSON_THROW_ON_ERROR));

        return $state;
    }

    private function owner(string $id): User
    {
        $owner = User::query()->findOrFail($id);
        abort_unless($owner->isAccountOwner(), 422, 'Target must be an owner or superadmin.');

        return $owner;
    }
}

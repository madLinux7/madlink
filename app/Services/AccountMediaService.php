<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MediaCategory;
use App\Http\Resources\AccountMediaResource;
use App\Http\Resources\MediaResource;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AccountMediaService
{
    public function canRead(User $user): bool
    {
        return $user->isAccountOwner()
        || $user
            ->pageAccesses()
            ->whereIn('media', ['read', 'write'])
            ->whereIn('page_id', $this->pages($user)->select('id'))
            ->exists();
    }

    public function canWriteUnused(User $user): bool
    {
        return $user->isAccountOwner()
        || $user
            ->pageAccesses()
            ->where('media', 'write')
            ->whereIn('page_id', $this->pages($user)->select('id'))
            ->exists();
    }

    public function pages(User $user): Builder
    {
        return Page::withoutGlobalScopes()->where('owner_user_id', $user->accountOwnerId());
    }

    public function query(User $user): Builder
    {
        abort_unless($this->canRead($user), 403);

        return Media::query()->where('account_owner_id', $user->accountOwnerId())->whereNull('pending_deletion_at');
    }

    public function assertMedia(User $user, Media $media): void
    {
        abort_unless($this->canRead($user), 403);
        abort_unless($media->account_owner_id === $user->accountOwnerId() && $media->pending_deletion_at === null, 404);
    }

    public function summary(User $user, AccountQuotaService $quotas): array
    {
        abort_unless($this->canRead($user), 403);

        return $quotas->transaction($user->accountOwnerId(), function (User $owner) use ($quotas): array {
            $categories = array_fill_keys(array_column(MediaCategory::cases(), 'value'), 0);
            Media::query()
                ->where('account_owner_id', $owner->id)
                ->whereNull('pending_deletion_at')
                ->select(['id', 'bytes'])
                ->with('usages:id,media_id,kind')
                ->chunkById(200, function ($media) use (&$categories): void {
                    foreach ($media as $file) {
                        $categories[MediaCategory::classify($file->usages->pluck('kind'))] += $file->bytes;
                    }
                });

            return [
                'quota' => $quotas->forOwner($owner)['quotas']['storage_bytes'],
                'categories' => $categories,
                'pending_bytes' => (int) Media::query()
                    ->where('account_owner_id', $owner->id)
                    ->whereNotNull('pending_deletion_at')
                    ->sum('bytes'),
            ];
        });
    }

    public function detail(User $user, Media $media): AccountMediaResource
    {
        $this->assertMedia($user, $media);
        $media
            ->load('usages')
            ->loadExists(['reservations as draft_reserved' => fn ($query) => $query->where('expires_at', '>', now())]);
        $this->decorate($user, [$media]);

        return new AccountMediaResource($media);
    }

    public function listing(User $user, string $category, int $page, ?string $search = null): array
    {
        $query = $this
            ->query($user)
            ->with('usages')
            ->withExists(['reservations as draft_reserved' => fn ($query) => $query->where('expires_at', '>', now())]);
        if ($category === 'unused') {
            $query->whereDoesntHave('usages')->whereDoesntHave('reservations', fn ($query) => $query->where(
                'expires_at',
                '>',
                now(),
            ));
        } elseif ($category === 'multiple') {
            $query->whereHas('usages', fn ($query) => $query
                ->selectRaw('media_id')
                ->groupBy('media_id')
                ->havingRaw(
                    "COUNT(DISTINCT CASE WHEN kind = 'profile-background' THEN 'background' ELSE kind END) > 1",
                ));
        } elseif ($category !== 'all') {
            $query->whereHas('usages', fn ($query) => $query->whereIn(
                'kind',
                $category === 'background' ? ['background', 'profile-background'] : [$category],
            ));
        }
        $this->filterFilename($query, $search);
        $media = $query->orderByDesc('id')->paginate(24, ['*'], 'page', $page);
        $this->decorate($user, $media->getCollection());

        return [
            'items' => AccountMediaResource::collection($media)->resolve(),
            'pagination' => [
                'current_page' => $media->currentPage(),
                'last_page' => $media->lastPage(),
                'total' => $media->total(),
                'per_page' => 24,
            ],
        ];
    }

    public function selectionListing(User $user, Page $page, ?string $kind, int $number, ?string $search = null): array
    {
        $query = Media::query()
            ->where('account_owner_id', $page->owner_user_id)
            ->whereNull('pending_deletion_at')
            ->with('usages')
            ->withExists(['reservations as draft_reserved' => fn ($query) => $query->where('expires_at', '>', now())]);
        if ($kind !== null) {
            $query->whereIn(
                'mime_type',
                $kind === 'background'
                    ? ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4', 'video/webm']
                    : ['image/jpeg', 'image/png', 'image/webp'],
            );
        }
        if ($kind === 'profile-image') {
            $query->where('width', '>=', (int) config('madlink.min_image_dimension'))->where(
                'height',
                '>=',
                (int) config('madlink.min_image_dimension'),
            );
            if (! $user->can('writeMedia', $page)) {
                $query->whereColumn('width', 'height');
            }
        }
        $this->filterFilename($query, $search);
        $media = $query->orderByDesc('id')->paginate(100, ['*'], 'page', $number);
        $this->decorate($user, $media->getCollection(), $page);

        return [
            'items' => MediaResource::collection($media)->resolve(),
            'pagination' => [
                'current_page' => $media->currentPage(),
                'last_page' => $media->lastPage(),
                'total' => $media->total(),
            ],
        ];
    }

    private function filterFilename(Builder $query, ?string $search): void
    {
        $search = trim($search ?? '');
        if ($search === '') {
            return;
        }
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            $query
                ->getConnection()
                ->getPdo()
                ->sqliteCreateFunction(
                    'madlink_media_casefold',
                    static fn (?string $value): string => mb_convert_case($value ?? '', MB_CASE_FOLD, 'UTF-8'),
                    1,
                    \PDO::SQLITE_DETERMINISTIC,
                );
            $literal = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                mb_convert_case($search, MB_CASE_FOLD, 'UTF-8'),
            );
            $query->whereRaw("madlink_media_casefold(display_name) LIKE ? ESCAPE '!'", ['%'.$literal.'%']);

            return;
        }
        $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $query->whereRaw("LOWER(display_name) LIKE LOWER(?) ESCAPE '!'", ['%'.$literal.'%']);
    }

    /** @param iterable<Media> $media */
    public function decorate(User $user, iterable $media, ?Page $context = null): void
    {
        $pageIds = collect($media)->flatMap(fn (Media $file) => $file->usages->pluck('page_id'))->unique();
        $pages = Page::withoutGlobalScopes()
            ->where('owner_user_id', $context->owner_user_id ?? $user->accountOwnerId())
            ->whereIn('id', $pageIds)
            ->get()
            ->keyBy('id');
        $grants = $user->pageAccesses()->whereIn('page_id', $pageIds)->get()->keyBy('page_id');
        $writeUnused = $this->canWriteUnused($user);
        foreach ($media as $file) {
            $canDelete = $file->usages->isEmpty() ? $writeUnused : true;
            $usages = [];
            foreach ($file->usages as $usage) {
                $page = $pages->get($usage->page_id);
                $grant = $grants->get($usage->page_id);
                $owner = $user->isSuperadmin() || $page !== null && $user->ownsPage($page);
                $canDelete = $canDelete && $page !== null && ($owner || $grant?->media->allowsWrite());
                if (
                    $page === null
                    || ! $owner
                    && (
                        $grant === null
                        || ! collect(['profile', 'design', 'links', 'support', 'analytics', 'media'])->contains(fn (string $scope): bool => $grant->{$scope}->allowsRead())
                    )
                ) {
                    continue;
                }
                $section = match ($usage->kind) {
                    'background', 'profile-background' => 'design',
                    'link-thumbnail' => 'links',
                    default => 'profile',
                };
                $editor = null;
                foreach (array_unique([$section, 'profile', 'links', 'design', 'support', 'analytics']) as $candidate) {
                    if (! ($owner || $grant->{$candidate}->allowsRead())) {
                        continue;
                    }

                    $dashboardOrigin = config('dashboard.origin');
                    $editorBase = $dashboardOrigin === null ? config('dashboard.path') : $dashboardOrigin.'/pages';
                    $editor = $editorBase.'/'.rawurlencode($page->slug).'/'.$candidate;
                    break;
                }
                $usages[] = [
                    'page_id' => $page->id,
                    'link_id' => $usage->link_id,
                    'kind' => MediaCategory::normalize($usage->kind),
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'is_published' => $page->is_published,
                    'public_url' => $page->is_published ? $page->publicUrl() : null,
                    'editor_url' => $editor,
                ];
            }
            $file->setAttribute('can_delete', $canDelete && ! $file->draft_reserved);
            $file->setAttribute('accessible_usages', $usages);
        }
    }
}

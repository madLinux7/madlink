<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaDeletionService
{
    public function __construct(
        private readonly AccountQuotaService $quotas,
    ) {}

    /** @param array<int, string> $ids
     *  @return array<string, mixed>
     */
    public function preview(Page|User $page, User $user, array $ids): array
    {
        return $this->quotas->transaction($this->ownerId($page), fn (): array => $this->snapshot($page, $user, $ids));
    }

    /** @param array<int, string> $ids
     *  @return array{pending: array<int, string>}
     */
    public function delete(Page|User $page, User $user, array $ids, string $confirmation): array
    {
        $this->quotas->transaction($this->ownerId($page), function () use ($page, $user, $ids, $confirmation): void {
            $snapshot = $this->snapshot($page, $user, $ids);
            abort_unless(
                hash_equals($snapshot['confirmation'], $confirmation)
                || collect($snapshot['items'])
                    ->every(fn (array $item): bool => $item['usages'] === [] && ! $item['draft_reserved'])
                && hash_equals($this->unusedConfirmation($snapshot['confirmation']), $confirmation),
                409,
                'Media usage changed. Request a new deletion preview.',
            );
            abort_if(
                collect($snapshot['items'])->contains(fn (array $item): bool => $item['draft_reserved']),
                409,
                'Media is reserved by an open draft.',
            );
            foreach (Media::query()->whereIn('id', $ids)->get() as $media) {
                foreach ($media->usages()->get()->groupBy('page_id') as $pageId => $usages) {
                    $affected = Page::withoutGlobalScopes()->findOrFail($pageId);
                    $domains = [];
                    foreach ($usages as $usage) {
                        if ($usage->link_id !== null) {
                            $link = $affected->links()->findOrFail($usage->link_id);
                            $link->update(['thumbnail_path' => null]);
                            $domains['links'] = true;
                        } else {
                            $field = match ($usage->kind) {
                                'profile-image', 'profile-background' => 'image_path',
                                'background' => 'background_path',
                                'og-image' => 'og_image_path',
                            };
                            $affected->{$field} = null;
                            $domains[$field === 'background_path' ? 'design' : 'profile'] = true;
                        }
                    }
                    $config = $affected->theme_config ?? [];
                    if (
                        ($config['background'] ?? null) === 'profile_pic'
                        && $affected->image_path === null
                        || ($config['background'] ?? null) === 'custom'
                        && $affected->background_path === null
                    ) {
                        $config['background'] = 'gradient';
                        unset($config['computed_accent_color']);
                        $affected->theme_config = $config;
                        $domains['design'] = true;
                    }
                    foreach (array_keys($domains) as $domain) {
                        $affected->{$domain.'_revision'}++;
                    }
                    $affected->save();
                }
                $media->forceFill(['pending_deletion_at' => now()])->save();
                DB::afterCommit(fn () => $this->removeFile($media->id));
            }
        });

        return [
            'pending' => Media::query()->whereIn('id', $ids)->whereNotNull('pending_deletion_at')->pluck('id')->all(),
        ];
    }

    private function ownerId(Page|User $context): string
    {
        return $context instanceof Page ? $context->owner_user_id : $context->accountOwnerId();
    }

    private function unusedConfirmation(string $confirmation): string
    {
        return hash_hmac('sha256', 'unused:'.$confirmation, config('app.key'));
    }

    public function unusedPreview(User $user): array
    {
        abort_unless(app(AccountMediaService::class)->canWriteUnused($user), 403);

        return $this->quotas->transaction($user->accountOwnerId(), function () use ($user): array {
            $ids = Media::query()
                ->where('account_owner_id', $user->accountOwnerId())
                ->whereNull('pending_deletion_at')
                ->whereDoesntHave('usages')
                ->whereDoesntHave('reservations', fn ($query) => $query->where('expires_at', '>', now()))
                ->pluck('id')
                ->all();
            $snapshot = $this->snapshot($user, $user, $ids);
            $snapshot['confirmation'] = $this->unusedConfirmation($snapshot['confirmation']);
            $snapshot['count'] = count($snapshot['items']);
            $snapshot['total_bytes'] = array_sum(array_column($snapshot['items'], 'bytes'));

            return $snapshot;
        });
    }

    public function sweep(int $limit): int
    {
        $deleted = 0;
        foreach (Media::query()->whereNotNull('pending_deletion_at')->limit($limit)->pluck('id') as $id) {
            $deleted += (int) $this->removeFile($id);
        }

        return $deleted;
    }

    public function removeFile(string $id): bool
    {
        $media = Media::query()->find($id);
        if ($media === null) {
            return true;
        }

        return $this->quotas->transaction($media->account_owner_id, function () use ($id): bool {
            $media = Media::query()->find($id);
            if ($media === null) {
                return true;
            }
            if (
                $media->pending_deletion_at === null
                || $media->usages()->exists()
                || $media->reservations()->where('expires_at', '>', now())->exists()
            ) {
                return false;
            }
            try {
                $disk = Storage::disk($media->disk);
                if ($disk->exists($media->path) && ! $disk->delete($media->path)) {
                    return false;
                }
                $media->reservations()->delete();
                $media->delete();

                return true;
            } catch (Throwable $exception) {
                report($exception);

                return false;
            }
        });
    }

    /** @param array<int, string> $ids
     *  @return array<string, mixed>
     */
    private function snapshot(Page|User $page, User $user, array $ids): array
    {
        $media = Media::query()
            ->where('account_owner_id', $this->ownerId($page))
            ->whereIn('id', $ids)
            ->whereNull('pending_deletion_at')
            ->with(['usages' => fn ($query) => $query->orderBy('id')])
            ->withExists(['reservations as draft_reserved' => fn ($query) => $query->where('expires_at', '>', now())])
            ->orderBy('id')
            ->get();
        abort_unless($media->count() === count($ids), 404);
        $affectedPages = Page::withoutGlobalScopes()
            ->whereIn('id', $media->flatMap(fn (Media $file) => $file->usages->pluck('page_id'))->unique())
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $writeUnused =
            $user->isSuperadmin()
            || $user->accountOwnerId() === $this->ownerId($page)
            && app(AccountMediaService::class)->canWriteUnused($user);
        $authorized = [];
        $items = [];
        foreach ($media as $file) {
            $usages = $file->usages;
            $pages = $affectedPages->only($usages->pluck('page_id')->all())->sortKeys()->values();
            if ($pages->isEmpty()) {
                abort_unless($writeUnused, 403);
            }
            foreach ($pages as $affected) {
                $authorized[$affected->id] ??= $user->can('writeMedia', $affected);
                abort_unless($authorized[$affected->id], 403);
            }
            $items[] = [
                'id' => $file->id,
                'display_name' => $file->display_name,
                'bytes' => $file->bytes,
                'draft_reserved' => (bool) $file->draft_reserved,
                'usages' => $usages->map(fn ($usage): array => [
                    'id' => $usage->id,
                    'page_id' => $usage->page_id,
                    'link_id' => $usage->link_id,
                    'kind' => $usage->kind,
                ])->all(),
                'pages' => $pages->map(fn (Page $affected): array => [
                    'id' => $affected->id,
                    'slug' => $affected->slug,
                    'title' => $affected->title,
                    'revisions' => [$affected->profile_revision, $affected->design_revision, $affected->links_revision],
                ])->all(),
            ];
        }

        return [
            'items' => $items,
            'confirmation' => hash_hmac('sha256', json_encode($items, JSON_THROW_ON_ERROR), config('app.key')),
        ];
    }
}

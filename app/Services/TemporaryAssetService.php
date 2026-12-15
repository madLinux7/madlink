<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UploadMediaType;
use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TemporaryAssetService
{
    private const string FAVICON_KIND = 'favicon';

    public function __construct(
        private readonly ColorService $colors,
        private readonly RestrictedHttpFetcher $remote,
        private readonly MediaCatalogService $catalog,
        private readonly MediaValidationService $validation,
        private readonly MediaDeletionService $deletions,
        private readonly MediaLimitsService $limits,
        private readonly ImageProcessingService $processor,
    ) {}

    /** @return array{key: string, url: string, mime_type: string} */
    public function stageMedia(Page $page, User $user, string $kind, UploadedFile $file, ?string $originalName = null, bool $prepared = false, ?TemporaryAsset $reservation = null): array
    {
        // A reservation comes from a remote fetch, which stored the download as `.webp` before its type was known.
        $type = $this->validation->validate($file, $kind, ! $prepared, allowSvg: $reservation === null);
        $source = $kind === 'image-source';
        $svg = $type === UploadMediaType::Svg;
        // The crop source and the share image become raster images, because link previews do not render SVG.
        $static = \in_array($type, [UploadMediaType::Jpeg, UploadMediaType::Png, UploadMediaType::Webp], true)
            || $svg && \in_array($kind, ['image-source', 'og-image'], true);
        $extension = $static ? ($source ? 'png' : 'webp') : $type->extension();
        $mime = $static ? ($source ? 'image/png' : 'image/webp') : $type->value;
        $asset = $reservation ?? $this->catalog->reserve($page, $user, $kind, $file->getSize());
        $asset->update([
            'path' => $reservation === null ? $asset->path.'.'.$extension : $asset->path,
            'mime_type' => $mime,
            'original_name' => $originalName ?? MediaNameService::fromUploadFilename($file->getClientOriginalName()),
        ]);
        try {
            Storage::disk('local')->makeDirectory(\dirname($asset->path));
            if ($svg) {
                $this->processor->storeSvg(
                    $file->getPathname(),
                    $asset->path,
                    $static ? $this->limits->maxImageDimension() : null,
                    $source,
                );
            } elseif ($static) {
                $this->processor->store($file->getPathname(), $asset->path, $this->limits->maxImageDimension(), $source);
            } else {
                $stream = fopen($file->getPathname(), 'rb');
                try {
                    if ($stream === false || ! Storage::disk('local')->put($asset->path, $stream)) {
                        throw new RuntimeException('The temporary upload could not be stored.');
                    }
                } finally {
                    if (\is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }
            $this->catalog->reconcile($asset);
        } catch (Throwable $exception) {
            $this->catalog->release($asset);
            throw $exception;
        }

        return ['key' => $asset->key, 'url' => route('api.page-temporary-assets.show', [$page, $asset->key], false), 'mime_type' => $mime];
    }

    /** @return array{key: string, url: string, mime_type: string} */
    public function stageSource(Page $page, User $user, string $kind, string $key, ?string $originalName = null): array
    {
        abort_if($kind === 'image-source', 422);

        return Cache::lock($this->assetLock('image-source', $key), 70)->block(5, function () use ($page, $user, $kind, $key, $originalName): array {
            $source = $this->ownedMedia($page, $user, $key, 'image-source');
            abort_if($source === null || ! Storage::disk($source->disk)->exists($source->path), 422);
            $file = new UploadedFile(Storage::disk($source->disk)->path($source->path), $source->original_name ?? 'image.png', $source->mime_type, null, true);

            return $this->stageMedia($page, $user, $kind, $file, $originalName ?? $source->original_name, prepared: true);
        });
    }

    public function storeSource(Page $page, User $user, string $kind, string $key, string $targetId): string
    {
        $staged = $this->stageSource($page, $user, $kind, $key);
        try {
            return $this->promoteMedia($page, $user, $staged['key'], $kind, $targetId)
                ?? throw new RuntimeException('The prepared media could not be stored.');
        } finally {
            $this->consumeMedia($page, $user, $staged['key'], $kind);
        }
    }

    /** @return array{key: string, url: string, mime_type: string} */
    public function stageRemoteMedia(Page $page, User $user, string $kind, string $url): array
    {
        $asset = $this->catalog->reserve($page, $user, $kind, $this->limits->maxMediaSize());
        $asset->update(['path' => $asset->path.'.webp']);
        try {
            $response = $this->remote->get($url, $this->limits->maxMediaSize());
            if (! $response->successful()) {
                throw new RuntimeException('The remote media response is not a supported image.');
            }
            $stream = $response->toPsrResponse()->getBody()->detach();
            try {
                if (! \is_resource($stream) || ! Storage::disk('local')->put($asset->path, $stream)) {
                    throw new RuntimeException('The temporary remote upload could not be stored.');
                }
            } finally {
                if (\is_resource($stream)) {
                    fclose($stream);
                }
            }
            $result = $this->stageMedia($page, $user, $kind,
                new UploadedFile(Storage::disk($asset->disk)->path($asset->path), 'remote', null, null, true), 'remote', reservation: $asset);

            return $result;
        } catch (Throwable $exception) {
            $this->catalog->release($asset);
            throw $exception;
        }
    }

    public function response(TemporaryAsset $asset): StreamedResponse
    {
        Cache::lock($this->assetLock($asset->kind, $asset->key), 10)->block(5, function () use ($asset): void {
            $freshAsset = TemporaryAsset::query()->find($asset->id);
            abort_if($freshAsset === null || $freshAsset->expires_at->isPast(), 404);
            $freshAsset->update(['expires_at' => now()->addDay()]);
        });

        return Storage::disk($asset->disk)->response($asset->path, null, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => $asset->mime_type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            ...UploadMediaType::sandboxHeaders((string) $asset->mime_type),
        ]);
    }

    public function previewMediaUrl(Page $page, User $user, string $key, string $kind): ?string
    {
        return $this->previewMedia($page, $user, $key, $kind)['url'] ?? null;
    }

    /** @return array{url: string, mime_type: ?string}|null */
    public function previewMedia(Page $page, User $user, string $key, string $kind): ?array
    {
        $asset = Cache::lock($this->assetLock($kind, $key), 10)->block(5, function () use (
            $page,
            $user,
            $key,
            $kind,
        ): ?TemporaryAsset {
            $asset = $this->ownedMedia($page, $user, $key, $kind);
            if ($asset === null) {
                return null;
            }
            $asset->update(['expires_at' => now()->addDay()]);

            return $asset;
        });
        if ($asset === null) {
            return null;
        }

        return [
            'url' => route('api.page-temporary-assets.show', [$page, $key], false),
            'mime_type' => $asset->mime_type,
        ];
    }

    public function mediaAccent(Page $page, User $user, string $key, string $kind): ?string
    {
        return Cache::lock($this->assetLock($kind, $key), 10)->block(5, function () use (
            $page,
            $user,
            $key,
            $kind,
        ): ?string {
            $asset = $this->ownedMedia($page, $user, $key, $kind);
            if ($asset === null || ! Storage::disk($asset->disk)->exists($asset->path)) {
                return null;
            }
            $asset->update(['expires_at' => now()->addDay()]);

            return $this->colors->computeAccentFromAbsolutePath(Storage::disk($asset->disk)->path($asset->path));
        });
    }

    /**
     * Checked here, not in ownedMedia, so reservations stay releasable after media write is revoked.
     *
     * @throws AuthorizationException
     */
    public function promoteMedia(Page $page, User $user, string $key, string $kind, string $targetId): ?string
    {
        Gate::forUser($user)->authorize('writeMedia', $page);

        return Cache::lock($this->assetLock($kind, $key), 10)->block(5, function () use (
            $page,
            $user,
            $key,
            $kind,
        ): ?string {
            $asset = $this->ownedMedia($page, $user, $key, $kind);
            if ($asset === null || ! Storage::disk($asset->disk)->exists($asset->path)) {
                return null;
            }

            if ($asset->media_id !== null) {
                return $asset->path;
            }

            if (! \in_array($kind, ['profile-image', 'og-image', 'background', 'link-thumbnail'], true)) {
                return null;
            }
            $mediaId = (string) Str::ulid();
            $path = $mediaId.'.'.pathinfo($asset->path, PATHINFO_EXTENSION);

            return $this->catalog->store($page, $user, $asset->original_name ?? 'image', $asset->size, function () use ($asset, $path): string {
                if (! Storage::disk('local')->copy($asset->path, $path)) {
                    throw new RuntimeException('The media file could not be stored.');
                }

                return $path;
            }, $asset, $path, $mediaId, $asset->mime_type === UploadMediaType::Svg->value);

        });
    }

    public function consumeMedia(Page $page, User $user, string $key, string $kind): void
    {
        Cache::lock($this->assetLock($kind, $key), 10)->block(5, function () use ($page, $user, $key, $kind): void {
            $asset = $this->ownedMedia($page, $user, $key, $kind);
            if ($asset === null) {
                return;
            }

            $this->catalog->release($asset);
        });
    }

    /** @return array{key: ?string, url: string, persistent: bool} */
    public function stageFavicon(Page $page, string $url): array
    {
        $host = FaviconService::hostFor($url);
        if ($host === null) {
            throw new RuntimeException('The URL does not contain a valid host.');
        }

        $key = hash('sha256', $host);
        $persistentPath = "uploads/favicons/{$host}.ico";
        if (Storage::disk('public')->exists($persistentPath)) {
            return ['key' => $key, 'url' => Storage::disk('public')->url($persistentPath), 'persistent' => true];
        }

        return Cache::lock($this->assetLock(self::FAVICON_KIND, $key), 10)->block(5, function () use (
            $host,
            $key,
        ): array {
            $path = "tmp/favicons/{$host}.ico";
            $asset = TemporaryAsset::query()->where('kind', self::FAVICON_KIND)->where('key', $key)->first();

            if ($asset === null || ! Storage::disk('public')->exists($path)) {
                $response = Http::timeout(5)->get(FaviconService::lookupUrl($host));
                $contentType = strtolower($response->header('Content-Type'));
                if (
                    ! $response->successful()
                    || ! str_starts_with($contentType, 'image/')
                    || \strlen($response->body()) > (512 * 1024)
                ) {
                    throw new RuntimeException('No usable favicon could be retrieved.');
                }
                // A failed write leaves an empty or short file that the exists() checks would trust.
                if (! Storage::disk('public')->put($path, $response->body())) {
                    Storage::disk('public')->delete($path);
                    Log::error('Favicon could not be stored.', ['path' => $path]);
                    throw new RuntimeException('No usable favicon could be retrieved.');
                }
            }

            $asset = TemporaryAsset::query()->updateOrCreate(
                ['kind' => self::FAVICON_KIND, 'key' => $key],
                [
                    'page_id' => null,
                    'user_id' => null,
                    'disk' => 'public',
                    'path' => $path,
                    'mime_type' => 'image/x-icon',
                    'size' => Storage::disk('public')->size($path),
                    'is_public' => true,
                    'expires_at' => now()->addDay(),
                ],
            );

            return ['key' => $asset->key, 'url' => Storage::disk('public')->url($path), 'persistent' => false];
        });
    }

    public function faviconPath(string $key, string $url, bool $promote = false): ?string
    {
        $host = FaviconService::hostFor($url);
        if ($host === null || ! hash_equals(hash('sha256', $host), $key)) {
            return null;
        }

        return Cache::lock($this->assetLock(self::FAVICON_KIND, $key), 10)->block(5, function () use (
            $host,
            $key,
            $promote,
        ): ?string {
            $persistentPath = "uploads/favicons/{$host}.ico";
            if (Storage::disk('public')->exists($persistentPath)) {
                return $persistentPath;
            }

            $asset = TemporaryAsset::query()->where('kind', self::FAVICON_KIND)->where('key', $key)->first();
            if ($asset === null || ! Storage::disk($asset->disk)->exists($asset->path)) {
                return null;
            }

            $asset->update(['expires_at' => now()->addDay()]);
            if (! $promote) {
                return $asset->path;
            }

            if (! Storage::disk('public')->exists($persistentPath)) {
                if (! Storage::disk('public')->copy($asset->path, $persistentPath)) {
                    // copy() leaves a partial target behind, which would count as the persistent favicon.
                    Storage::disk('public')->delete($persistentPath);

                    return null;
                }
            }

            return $persistentPath;
        });
    }

    public function sweepExpired(int $limit = 500): int
    {
        $assetIds = TemporaryAsset::query()
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->pluck('id');
        $deleted = 0;
        foreach ($assetIds as $assetId) {
            $asset = TemporaryAsset::query()->find($assetId);
            if ($asset === null) {
                continue;
            }
            $deleted += Cache::lock($this->assetLock($asset->kind, $asset->key), 10)->block(5, function () use (
                $assetId,
            ): int {
                $lockedAsset = TemporaryAsset::query()->find($assetId);
                if ($lockedAsset === null || $lockedAsset->expires_at->isFuture()) {
                    return 0;
                }

                return $this->catalog->release($lockedAsset, onlyExpired: true) ? 1 : 0;
            });
        }

        $deleted += $this->deletions->sweep($limit);

        return $deleted;
    }

    private function ownedMedia(Page $page, User $user, string $key, string $kind): ?TemporaryAsset
    {
        if (! $user->can('readMedia', $page)) {
            return null;
        }

        return TemporaryAsset::query()
            ->whereBelongsTo($page)
            ->whereBelongsTo($user)
            ->where('kind', $kind)
            ->where('key', $key)
            ->where('expires_at', '>', now())
            ->where('account_owner_id', $page->owner_user_id)
            ->first();
    }

    private function assetLock(string $kind, string $key): string
    {
        return "temporary-asset:{$kind}:{$key}";
    }
}

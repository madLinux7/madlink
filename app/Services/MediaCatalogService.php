<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApiErrorCode;
use App\Enums\QuotaType;
use App\Enums\UploadMediaType;
use App\Exceptions\ApiValidationException;
use App\Models\Link;
use App\Models\Media;
use App\Models\MediaUsage;
use App\Models\Page;
use App\Models\TemporaryAsset;
use App\Models\User;
use Closure;
use finfo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MediaCatalogService
{
    public function __construct(
        private readonly AccountQuotaService $quotas,
    ) {}

    public function reserve(
        Page $page,
        ?User $user,
        string $kind,
        int $bytes,
        string $disk = 'local',
        ?string $path = null,
    ): TemporaryAsset {
        return $this->quotas->transaction($page->owner_user_id, function (User $owner) use (
            $page,
            $user,
            $kind,
            $bytes,
            $disk,
            $path,
        ): TemporaryAsset {
            $this->quotas->assertGrowth($owner, QuotaType::StorageBytes, $bytes);
            $key = (string) Str::ulid();

            return TemporaryAsset::query()->create([
                'account_owner_id' => $owner->id,
                'user_id' => $user?->id,
                'page_id' => $page->id,
                'kind' => $kind,
                'key' => $key,
                'disk' => $disk,
                'path' => $path ?? "tmp/{$kind}/{$key}",
                'reserved_bytes' => $bytes,
                'size' => 0,
                'is_public' => false,
                'expires_at' => now()->addDay(),
            ]);
        });
    }

    public function reserveLibrary(Page $page, User $user, Media $media, string $kind): TemporaryAsset
    {
        return $this->quotas->transaction($page->owner_user_id, function () use (
            $page,
            $user,
            $media,
            $kind,
        ): TemporaryAsset {
            $media->refresh();
            abort_unless($media->pending_deletion_at === null, 409, 'This library file is being deleted.');
            abort_unless($media->account_owner_id === $page->owner_user_id, 404);
            if (! \in_array($media->mime_type, UploadMediaType::libraryTypes($kind), true)) {
                throw ApiValidationException::forField('media_id', ApiErrorCode::UnsuitableLibraryFile);
            }
            $fault = $kind === 'profile-image'
                ? MediaValidationService::profileImageFault((int) $media->width, (int) $media->height)
                : null;
            if ($fault !== null) {
                throw ApiValidationException::forField('media_id', ApiErrorCode::ProfileImageDimensions, $fault);
            }
            abort_unless(Storage::disk($media->disk)->exists($media->path), 409, 'The file of this library entry is missing.');

            return TemporaryAsset::query()->create([
                'account_owner_id' => $page->owner_user_id,
                'user_id' => $user->id,
                'page_id' => $page->id,
                'media_id' => $media->id,
                'kind' => $kind,
                'key' => (string) Str::ulid(),
                'disk' => $media->disk,
                'path' => $media->path,
                'mime_type' => $media->mime_type,
                'original_name' => $media->display_name,
                'size' => $media->bytes,
                'reserved_bytes' => 0,
                'expires_at' => now()->addDay(),
            ]);
        });
    }

    public function renew(TemporaryAsset $asset): TemporaryAsset
    {
        return $this->quotas->transaction($asset->account_owner_id, function () use ($asset): TemporaryAsset {
            $asset->refresh();
            abort_if($asset->expires_at->isPast(), 410);
            $asset->update(['expires_at' => now()->addDay()]);

            return $asset;
        });
    }

    public function reconcile(TemporaryAsset $asset): void
    {
        $this->quotas->transaction($asset->account_owner_id, function (User $owner) use ($asset): void {
            $asset->refresh();
            $size = Storage::disk($asset->disk)->size($asset->path);
            $this->quotas->assertGrowth($owner, QuotaType::StorageBytes, $size - $asset->reserved_bytes);
            $asset->update(['reserved_bytes' => $size, 'size' => $size]);
        });
    }

    public function release(TemporaryAsset $asset, bool $onlyExpired = false): bool
    {
        $operation = function () use ($asset, $onlyExpired): bool {
            $fresh = TemporaryAsset::query()->find($asset->id);
            if ($fresh === null) {
                return true;
            }
            if ($onlyExpired && $fresh->expires_at->isFuture()) {
                return false;
            }
            if ($fresh->media_id === null) {
                try {
                    $disk = Storage::disk($fresh->disk);
                    if ($disk->exists($fresh->path) && ! $disk->delete($fresh->path)) {
                        Log::warning('Media cleanup failed', ['asset_id' => $fresh->id]);

                        return false;
                    }
                    if (str_starts_with($fresh->path, 'tmp/')) {
                        // The raw download of a web address stays behind when the request is killed.
                        $disk->delete(\dirname($fresh->path).'/'.pathinfo($fresh->path, PATHINFO_FILENAME));
                    }
                } catch (Throwable $exception) {
                    report($exception);

                    return false;
                }
            }
            $fresh->delete();

            return true;
        };

        return $asset->account_owner_id === null
            ? $operation()
            : $this->quotas->transaction($asset->account_owner_id, $operation);
    }

    /**
     * @param  Closure(): string  $write
     * @param  bool  $svg  Whether the written file is sanitizer output
     */
    public function store(
        Page $page,
        ?User $user,
        string $name,
        int $bytes,
        Closure $write,
        ?TemporaryAsset $reservation = null,
        ?string $outputPath = null,
        ?string $mediaId = null,
        bool $svg = false,
    ): string {
        $asset = $reservation ?? $this->reserve($page, $user, 'processing', $bytes, 'local', $outputPath);
        $path = $outputPath;
        $sourceCleanup = null;
        try {
            $path = $write();
            if (! Storage::disk('local')->exists($path)) {
                throw new RuntimeException('The media file could not be stored.');
            }
            $result = $this->quotas->transaction($page->owner_user_id, function (User $owner) use (
                $asset,
                $page,
                $path,
                $name,
                $user,
                $mediaId,
                $svg,
                &$sourceCleanup,
            ): string {
                $asset->refresh();
                if ($asset->media_id !== null) {
                    $media = Media::query()
                        ->whereKey($asset->media_id)
                        ->where('account_owner_id', $owner->id)
                        ->firstOrFail();
                    if ($media->disk !== 'local' || $media->path !== $path) {
                        $sourceCleanup = $this->reserveCleanup($page, $user, $path);
                    }

                    return $media->path;
                }
                $size = Storage::disk('local')->size($path);
                $this->quotas->assertGrowth($owner, QuotaType::StorageBytes, $size - $asset->reserved_bytes);
                $media = $this->register($owner->id, 'local', $path, $name, $user?->id, $mediaId, $svg);
                if ($asset->path !== $path && Storage::disk($asset->disk)->exists($asset->path)) {
                    $sourceCleanup = $this->reserveCleanup($page, $user, $asset->path, $asset->disk);
                }
                $asset->update([
                    'media_id' => $media->id,
                    'disk' => 'local',
                    'path' => $path,
                    'size' => $size,
                    'reserved_bytes' => 0,
                    'mime_type' => $media->mime_type,
                ]);

                return $path;
            });
            if ($sourceCleanup !== null) {
                try {
                    $this->release($sourceCleanup);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            return $result;
        } catch (Throwable $exception) {
            if ($reservation === null) {
                if (Storage::disk($asset->disk)->exists($asset->path)) {
                    $asset->update([
                        'reserved_bytes' => Storage::disk($asset->disk)->size($asset->path),
                        'expires_at' => now(),
                    ]);
                }
                $this->release($asset);
            } elseif (isset($path)) {
                $cleanup = $this->reserveCleanup($page, $user, $path);
                $this->release($cleanup);
            }
            throw $exception;
        } finally {
            if ($reservation === null && $asset->fresh()?->media_id !== null) {
                $this->release($asset);
            }
        }
    }

    private function reserveCleanup(Page $page, ?User $user, string $path, string $disk = 'local'): TemporaryAsset
    {
        return $this->quotas->transaction(
            $page->owner_user_id,
            fn (): TemporaryAsset => TemporaryAsset::query()->create([
                'account_owner_id' => $page->owner_user_id,
                'user_id' => $user?->id,
                'page_id' => $page->id,
                'kind' => 'cleanup',
                'key' => (string) Str::ulid(),
                'disk' => $disk,
                'path' => $path,
                'reserved_bytes' => Storage::disk($disk)->exists($path) ? Storage::disk($disk)->size($path) : 0,
                'expires_at' => now(),
            ]),
        );
    }

    public function discardUnattached(string $path): bool
    {
        $media = Media::query()->where('disk', 'local')->where('path', $path)->first();
        if ($media === null) {
            return false;
        }

        return $this->quotas->transaction($media->account_owner_id, function () use ($media): bool {
            if ($media->usages()->exists() || $media->reservations()->exists()) {
                return false;
            }
            try {
                $disk = Storage::disk($media->disk);
                if ($disk->exists($media->path) && ! $disk->delete($media->path)) {
                    return false;
                }
            } catch (Throwable $exception) {
                report($exception);

                return false;
            }
            $media->delete();

            return true;
        });
    }

    public function register(
        string $ownerId,
        string $disk,
        string $path,
        ?string $name = null,
        ?string $uploaderId = null,
        ?string $mediaId = null,
        bool $svg = false,
    ): Media {
        $existing = Media::query()->where('disk', $disk)->where('path', $path)->first();
        if ($existing !== null) {
            if ($existing->account_owner_id !== $ownerId) {
                throw new RuntimeException('A media path belongs to another account.');
            }

            return $existing;
        }
        $storage = Storage::disk($disk);
        if (! $storage->exists($path)) {
            throw new RuntimeException('A referenced media file is missing.');
        }
        $absolute = $storage->path($path);
        // An SVG keeps the type its upload was sanitized as and has no pixel size: finfo misreads one that starts
        // with a comment, and getimagesize would report `210mm` as 210 pixels.
        $dimensions = $svg ? false : @getimagesize($absolute);

        $media = new Media([
            'account_owner_id' => $ownerId,
            'uploader_id' => $uploaderId,
            'disk' => $disk,
            'path' => $path,
            'display_name' => $name ?? MediaNameService::fromUploadFilename(basename($path)),
            'mime_type' => $svg ? UploadMediaType::Svg->value : new finfo(FILEINFO_MIME_TYPE)->file($absolute),
            'bytes' => $storage->size($path),
            'width' => $dimensions ? $dimensions[0] : null,
            'height' => $dimensions ? $dimensions[1] : null,
        ]);
        if ($mediaId !== null) {
            $media->id = $mediaId;
        }
        $media->save();

        return $media;
    }

    public function syncPage(Page $page): void
    {
        $paths = [
            'profile-image' => $page->image_path,
            'background' => $page->background_path,
            'og-image' => $page->og_image_path,
            'profile-background' => ($page->theme_config['background'] ?? null) === 'profile_pic'
                ? $page->image_path
                : null,
        ];
        foreach ($paths as $kind => $path) {
            $this->syncSlot($page, $kind, $path);
        }
    }

    public function syncLink(Link $link): void
    {
        $page = Page::withoutGlobalScopes()->findOrFail($link->page_id);
        $this->syncSlot($page, 'link-thumbnail', $link->thumbnail_path, $link);
    }

    private function syncSlot(Page $page, string $kind, ?string $path, ?Link $link = null): void
    {
        $slot = ($link->id ?? $page->id).':'.$kind;
        if ($path === null) {
            MediaUsage::query()->where('slot', $slot)->delete();

            return;
        }
        $media = Media::query()
            ->where('disk', 'local')
            ->where('path', $path)
            ->whereNull('pending_deletion_at')
            ->where('account_owner_id', $page->owner_user_id)
            ->first();
        if ($media === null) {
            throw new RuntimeException('The referenced path is not in the account media catalog.');
        }
        MediaUsage::query()->updateOrCreate(['slot' => $slot], [
            'media_id' => $media->id,
            'page_id' => $page->id,
            'link_id' => $link?->id,
            'kind' => $kind,
        ]);
    }
}

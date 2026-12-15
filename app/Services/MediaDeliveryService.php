<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UploadMediaType;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaDeliveryService
{
    public function preload(Page $page): void
    {
        if ($page->id === null) {
            return;
        }
        $key = 'media-page:'.$page->id;
        if (request()->attributes->has($key)) {
            return;
        }
        $map = request()->attributes->get('media-paths', []);
        foreach (Media::query()->whereHas('usages', fn ($query) => $query->where(
            'page_id',
            $page->id,
        ))->get() as $media) {
            $map[$media->path] = $media;
        }
        request()->attributes->set('media-paths', $map);
        request()->attributes->set($key, true);
    }

    public function mimeType(?string $path): ?string
    {
        return $this->findPath($path)?->mime_type;
    }

    public function publicUrl(?string $path): ?string
    {
        $media = $this->findPath($path);

        return $media === null ? null : route('media.public', $media->public_access_id);
    }

    public function privateUrl(?string $path, Page $page): ?string
    {
        $this->preload($page);
        $media = $this->findPath($path);

        return $media === null ? null : route('api.media.file', [$page->slug, $media->id], false);
    }

    public function viewUrl(?string $path, Page $page): ?string
    {
        $this->preload($page);

        return request()->is('preview/*', 'api/*')
            ? $this->privateUrl($path, $page)
            : $this->publicUrl($path);
    }

    public function canRead(User $user, Page $page, Media $media): bool
    {
        if ($media->account_owner_id !== $page->owner_user_id) {
            return false;
        }
        if ($user->can('readMedia', $page)) {
            return true;
        }

        foreach ($media->usages()->where('page_id', $page->id)->get() as $usage) {
            $ability = match ($usage->kind) {
                'profile-image', 'og-image' => 'readProfile',
                'background', 'profile-background' => 'readDesign',
                'link-thumbnail' => 'readLinks',
                default => null,
            };
            if ($ability !== null && $user->can($ability, $page)) {
                return true;
            }
        }

        return false;
    }

    public function isPublic(Media $media): bool
    {
        return $media
            ->usages()
            ->whereIn('page_id', Page::withoutGlobalScopes()->where('is_published', true)->select('id'))
            ->exists();
    }

    public function response(Media $media): BinaryFileResponse
    {
        $disk = Storage::disk($media->disk);
        abort_unless($media->pending_deletion_at === null, 404);
        abort_unless($disk->exists($media->path), 404);
        abort_unless(UploadMediaType::tryFrom($media->mime_type) !== null, 404);

        return response()->file($disk->path($media->path), [
            'Content-Type' => $media->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Vary' => 'Cookie, Authorization',
            ...UploadMediaType::sandboxHeaders((string) $media->mime_type),
        ])->setPrivate();
    }

    private function findPath(?string $path): ?Media
    {
        if ($path === null) {
            return null;
        }
        $map = request()->attributes->get('media-paths', []);
        if (! \array_key_exists($path, $map)) {
            $map[$path] = Media::query()->where('path', $path)->first();
            request()->attributes->set('media-paths', $map);
        }

        return $map[$path];
    }
}

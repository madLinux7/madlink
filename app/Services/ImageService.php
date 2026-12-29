<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ImageService
{
    public function __construct(
        private readonly RestrictedHttpFetcher $remote,
        private readonly MediaCatalogService $catalog,
        private readonly MediaValidationService $validation,
        private readonly MediaLimitsService $limits,
        private readonly ImageProcessingService $processor,
    ) {}

    public function storeProfileImageFromUrl(string $url, string $pageId): ?string
    {
        $page = Page::withoutGlobalScopes()->findOrFail($pageId);
        $asset = $this->catalog->reserve(
            $page,
            auth()->user(),
            'remote-profile',
            $this->limits->maxMediaSize(),
        );
        try {
            $response = $this->remote->get($url, $this->limits->maxMediaSize());
            if (! $response->successful()) {
                throw new RuntimeException('The remote image could not be downloaded.');
            }
            $stream = $response->toPsrResponse()->getBody()->detach();
            try {
                if (! \is_resource($stream) || ! Storage::disk('local')->put($asset->path, $stream)) {
                    throw new RuntimeException('The remote image could not be staged.');
                }
            } finally {
                if (\is_resource($stream)) {
                    fclose($stream);
                }
            }
            $file = new UploadedFile(Storage::disk('local')->path($asset->path), 'profile', null, null, true);

            $this->validation->validate($file, 'profile-image');
            $mediaId = (string) Str::ulid();
            $path = $mediaId.'.webp';

            return $this->catalog->store($page, auth()->user(), 'profile', function () use ($file, $path): string {
                $this->processor->store($file->getPathname(), $path, $this->limits->maxImageDimension());

                return $path;
            }, $asset, $path, $mediaId);
        } finally {
            $this->catalog->release($asset);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UploadMediaType;
use App\Models\Link;
use App\Models\Page;
use App\Models\TemporaryAsset;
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

    public function storeProfileImage(UploadedFile $file, string $pageId, ?TemporaryAsset $reservation = null): string
    {
        return $this->store(
            $file,
            Page::withoutGlobalScopes()->findOrFail($pageId),
            $this->limits->maxImageDimension(),
            $reservation,
            square: true,
        );
    }

    public function storeThumbnail(UploadedFile $file, string $linkId, ?TemporaryAsset $reservation = null): string
    {
        $pageId = $reservation->page_id ?? Link::query()->findOrFail($linkId)->page_id;

        return $this->store(
            $file,
            Page::withoutGlobalScopes()->findOrFail($pageId),
            $this->limits->maxImageDimension(),
            $reservation,
        );
    }

    public function storeBackgroundImage(
        UploadedFile $file,
        string $pageId,
        ?TemporaryAsset $reservation = null,
    ): string {
        return $this->store(
            $file,
            Page::withoutGlobalScopes()->findOrFail($pageId),
            $this->limits->maxImageDimension(),
            $reservation,
            animated: true,
        );
    }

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

            return $this->store(
                $file,
                $page,
                $this->limits->maxImageDimension(),
                $asset,
                square: true,
            );
        } finally {
            $this->catalog->release($asset);
        }
    }

    private function store(
        UploadedFile $file,
        Page $page,
        int $maxDimension,
        ?TemporaryAsset $reservation,
        bool $square = false,
        bool $animated = false,
    ): string {
        $type = $this->validation->validate($file, $square ? 'profile-image' : ($animated ? 'background' : 'link-thumbnail'));
        $svg = $type === UploadMediaType::Svg;
        $passthrough = $svg || \in_array($type, [UploadMediaType::Gif, UploadMediaType::Mp4, UploadMediaType::Webm], true);
        $mediaId = (string) Str::ulid();
        $path = $mediaId.'.'.($passthrough ? $type->extension() : 'webp');
        $name = $reservation->original_name ?? MediaNameService::fromUploadFilename($file->getClientOriginalName());

        return $this->catalog->store(
            $page,
            auth()->user(),
            $name,
            $file->getSize(),
            function () use ($file, $svg, $passthrough, $maxDimension, $path): string {
                if ($svg) {
                    $this->processor->storeSvg($file->getPathname(), $path);
                } elseif ($passthrough) {
                    $stream = fopen($file->getPathname(), 'rb');
                    try {
                        if ($stream === false || ! Storage::disk('local')->put($path, $stream)) {
                            throw new RuntimeException('The media file could not be stored.');
                        }
                    } finally {
                        if (\is_resource($stream)) {
                            fclose($stream);
                        }
                    }
                } else {
                    $this->processor->store($file->getPathname(), $path, $maxDimension);
                }

                return $path;
            },
            $reservation,
            $path,
            $mediaId,
            $svg,
        );
    }
}

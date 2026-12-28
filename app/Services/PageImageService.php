<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PageImageSlot;
use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Puts an image on a page or takes it off through the content save, which also updates accent color and background. */
class PageImageService
{
    public function __construct(
        private readonly PageContentSaveService $contentSave,
        private readonly TemporaryAssetService $assets,
        private readonly MediaCatalogService $catalog,
        private readonly SvgSanitizer $svg,
    ) {}

    /**
     * Runs under the account lock, so nothing changes the page between reading the versions and the save.
     *
     * @param  UploadedFile|Media|string|null  $image  a file, a library file, a web address, or null to empty the place
     * @param  array<string, int>  $sentRevisions  the versions the client knows
     * @param  bool  $checkRevision  false when the caller has made sure that the place itself is unchanged
     * @return array{status: int, message: string, data?: array{revisions: array<string, int>, outdated_revisions: list<string>}, errors?: array<string, mixed>}
     */
    public function place(
        Request $request,
        Page $page,
        PageImageSlot $slot,
        UploadedFile|Media|string|null $image,
        array $sentRevisions,
        ?string $linkId = null,
        bool $checkRevision = true,
    ): array {
        $user = $request->user();
        $area = $slot->area();
        $before = $page->revisions();
        $key = $image === null ? null : $this->stage($page, $user, $slot, $image);
        try {
            $result = $this->contentSave->save($page, $user, (string) Str::ulid(), [
                'revisions' => [$area => $checkRevision ? $sentRevisions[$area] : $before[$area]],
                $area => $slot === PageImageSlot::LinkThumbnail
                    ? ['items' => $this->linksWithThumbnail($page, $user, (string) $linkId, $key)]
                    : [$slot->assetField() => $key],
            ], $request);
        } finally {
            if ($key !== null) {
                $this->assets->consumeMedia($page, $user, $key, $slot->value);
            }
        }
        if ($result['status'] === 200) {
            $after = Page::withoutGlobalScopes()->findOrFail($page->id)->revisions();
            $result['data'] = self::knownRevisions($sentRevisions, $before, $after);
        }

        return $result;
    }

    /** Identifies the image that is in the place now. */
    public function fingerprint(Page $page, PageImageSlot $slot, ?string $linkId): string
    {
        return hash('sha256', (string) match ($slot) {
            PageImageSlot::ProfileImage => $page->image_path,
            PageImageSlot::ShareImage => $page->og_image_path,
            PageImageSlot::Background => $page->background_path,
            PageImageSlot::LinkThumbnail => $page->links()->findOrFail($linkId)->thumbnail_path,
        });
    }

    /**
     * A new version is only returned for an area whose sent version was current. Otherwise the client would get the
     * number of a change it never saw, and its next write would overwrite that change.
     *
     * @param  array<string, int>  $sent
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     * @return array{revisions: array<string, int>, outdated_revisions: list<string>}
     */
    private static function knownRevisions(array $sent, array $before, array $after): array
    {
        $current = array_intersect_assoc($sent, $before);

        return [
            'revisions' => array_intersect_key($after, $current),
            'outdated_revisions' => array_keys(array_diff_key($sent, $current)),
        ];
    }

    private function stage(Page $page, User $user, PageImageSlot $slot, UploadedFile|Media|string $image): string
    {
        if ($image instanceof Media) {
            return $this->catalog->reserveLibrary($page, $user, $image, $slot->value)->key;
        }
        if (\is_string($image)) {
            return $this->assets->stageRemoteMedia($page, $user, $slot->value, $image)['key'];
        }
        if ($slot !== PageImageSlot::ProfileImage || ! $this->svg->isSvg($image->getPathname())) {
            return $this->assets->stageMedia($page, $user, $slot->value, $image)['key'];
        }

        // The profile image is always a raster image, so an SVG is rendered first.
        $source = $this->assets->stageMedia($page, $user, 'image-source', $image)['key'];
        try {
            return $this->assets->stageSource($page, $user, $slot->value, $source)['key'];
        } finally {
            $this->assets->consumeMedia($page, $user, $source, 'image-source');
        }
    }

    /**
     * The content save deletes links that are missing, so everyone who may write links sends all of them.
     *
     * @return list<array<string, string|null>>
     */
    private function linksWithThumbnail(Page $page, User $user, string $linkId, ?string $key): array
    {
        $thumbnail = [PageImageSlot::LinkThumbnail->assetField() => $key];
        if (! $user->can('writeLinks', $page)) {
            return [['id' => $linkId, ...$thumbnail]];
        }

        return $page->links()->orderBy('sort_order')->get(['id', 'title', 'url'])->map(static fn ($link): array => [
            ...$link->only(['id', 'title', 'url']),
            ...($link->id === $linkId ? $thumbnail : []),
        ])->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\QuotaType;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

class LinkImportService
{
    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly FaviconService $faviconService,
        private readonly TemporaryAssetService $assets,
        private readonly MediaCatalogService $catalog,
    ) {}

    /**
     * @param  list<array{title: string, url: string, thumbnail_url?: ?string}>  $linksInput
     * @return list<Link>
     */
    public function import(Page $page, User $user, array $linksInput, bool $importThumbnails): array
    {
        $linksInput = array_values($linksInput);

        $urls = collect($linksInput)->pluck('url')->unique()->toArray();
        $favicons = $this->faviconService->fetchBatch($urls);

        $thumbnailUrls = [];
        if ($importThumbnails) {
            foreach ($linksInput as $index => $linkData) {
                if (empty($linkData['thumbnail_url'])) {
                    continue;
                }

                $thumbnailUrls[$index] = $linkData['thumbnail_url'];
            }
        }
        $staged = [];
        $paths = [];
        $ids = [];
        $createdLinks = [];
        try {
            $this->quotas->transaction($page->owner_user_id, fn (User $owner) => $this->quotas->assertGrowth(
                $owner,
                QuotaType::Links,
                count($linksInput),
            ));
            foreach ($thumbnailUrls as $index => $url) {
                $staged[$index] = $this->assets->stageRemoteMedia($page, $user, 'link-thumbnail', $url);
            }
            foreach ($linksInput as $index => $input) {
                $ids[$index] = (string) Str::ulid();
                if (isset($staged[$index])) {
                    $paths[$index] = $this->assets->promoteMedia(
                        $page,
                        $user,
                        $staged[$index]['key'],
                        'link-thumbnail',
                        $ids[$index],
                    );
                }
            }
            $this->quotas->transaction($page->owner_user_id, function (User $owner) use (
                $page,
                $linksInput,
                $favicons,
                $paths,
                $ids,
                &$createdLinks,
            ): void {
                $this->quotas->assertGrowth($owner, QuotaType::Links, count($linksInput));
                $sort = $page->links()->max('sort_order') ?? 0;
                foreach ($linksInput as $index => $input) {
                    $link = new Link;
                    $link->forceFill([
                        'id' => $ids[$index],
                        'page_id' => $page->id,
                        'title' => $input['title'],
                        'url' => $input['url'],
                        'sort_order' => ++$sort,
                        'favicon_path' => $favicons[$input['url']] ?? null,
                        'is_visible' => true,
                        'thumbnail_path' => $paths[$index] ?? null,
                        'thumbnail_type' => isset($paths[$index]) ? 'rect' : null,
                    ]);
                    $link->save();
                    $createdLinks[] = $link;
                }
                $page->increment('links_revision');
            });
        } catch (Throwable $exception) {
            foreach ($staged as $draft) {
                $this->assets->consumeMedia($page, $user, $draft['key'], 'link-thumbnail');
            }
            foreach ($paths as $path) {
                $this->catalog->discardUnattached($path);
            }
            throw $exception;
        }
        foreach ($staged as $draft) {
            $this->assets->consumeMedia($page, $user, $draft['key'], 'link-thumbnail');
        }

        return $createdLinks;
    }
}

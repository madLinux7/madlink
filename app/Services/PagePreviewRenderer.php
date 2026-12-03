<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Legal;
use App\Models\Link;
use App\Models\Page;
use App\Models\User;
use App\Theming\ThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

readonly class PagePreviewRenderer
{
    public function __construct(
        private PageViewDataService $pageViewDataService,
        private TemporaryAssetService $temporaryAssets,
        private ThemeRegistry $themes,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function revisionConflict(Page $page, array $payload): ?array
    {
        if (
            ! isset($payload['link_delta'])
            || (int) $payload['link_delta']['base_revision'] === $page->links_revision
        ) {
            return null;
        }

        return [
            'data' => ['revision' => $payload['revision']],
            'message' => 'Page links changed while they were being edited.',
            'errors' => [
                'conflicting_domains' => ['links'],
                'revisions' => [
                    'profile' => $page->profile_revision,
                    'design' => $page->design_revision,
                    'support' => $page->support_revision,
                    'links' => $page->links_revision,
                    'legal' => $page->legal_revision,
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $payload */
    public function render(Request $request, Page $persistedPage, array $payload): string
    {
        return $this->themes->locked(function () use ($request, $persistedPage, $payload): string {
            $this->themes->requireAvailable($payload['page']['theme'] ?? $persistedPage->theme);
            $page = $persistedPage->replicate();
            $page->id = $persistedPage->id;
            $page->slug = $persistedPage->slug;
            $page->exists = false;

            $pageFields = $payload['page'] ?? [];
            /** @var User $user */
            $user = $request->user();
            if (array_key_exists('image_asset_key', $pageFields)) {
                $key = $pageFields['image_asset_key'];
                unset($pageFields['image_asset_key']);
                $profileMedia = $key === null
                    ? null
                    : $this->temporaryAssets->previewMedia($persistedPage, $user, $key, 'profile-image');
                $page->image_path = $profileMedia['url'] ?? null;
                $page->setAttribute('preview_image_url', $page->image_path);
                $page->setAttribute('preview_image_mime_type', $profileMedia['mime_type'] ?? null);
            }
            if (array_key_exists('background_asset_key', $pageFields)) {
                $key = $pageFields['background_asset_key'];
                unset($pageFields['background_asset_key']);
                $backgroundMedia = $key === null
                    ? null
                    : $this->temporaryAssets->previewMedia($persistedPage, $user, $key, 'background');
                $page->background_path = $backgroundMedia['url'] ?? null;
                $page->setAttribute('preview_background_url', $page->background_path);
                $page->setAttribute('preview_background_mime_type', $backgroundMedia['mime_type'] ?? null);
            }
            if (array_key_exists('theme_config', $pageFields)) {
                $pageFields['theme_config'] = $this->mergeThemeConfig(
                    $persistedPage->theme_config ?? [],
                    $pageFields['theme_config'] ?? [],
                );
            }
            $effectiveConfig = $pageFields['theme_config'] ?? $persistedPage->theme_config ?? [];
            if (
                array_key_exists('image_asset_key', $payload['page'] ?? [])
                && ($effectiveConfig['background'] ?? null) === 'profile_pic'
            ) {
                if ($payload['page']['image_asset_key'] === null) {
                    unset($effectiveConfig['computed_accent_color']);
                    $effectiveConfig['background'] = 'gradient';
                } else {
                    $effectiveConfig['computed_accent_color'] = $this->temporaryAssets->mediaAccent(
                        $persistedPage,
                        $user,
                        $payload['page']['image_asset_key'],
                        'profile-image',
                    );
                }
                $pageFields['theme_config'] = $effectiveConfig;
            }
            if (
                isset($payload['page']['background_asset_key'])
                && ! array_key_exists('background', $payload['page']['theme_config'] ?? [])
            ) {
                $effectiveConfig['background'] = 'custom';
            }
            if (
                array_key_exists('background_asset_key', $payload['page'] ?? [])
                && ($effectiveConfig['background'] ?? null) === 'custom'
            ) {
                if ($payload['page']['background_asset_key'] === null) {
                    unset($effectiveConfig['computed_accent_color']);
                    $effectiveConfig['background'] = 'gradient';
                } else {
                    $effectiveConfig['computed_accent_color'] = $this->temporaryAssets->mediaAccent(
                        $persistedPage,
                        $user,
                        $payload['page']['background_asset_key'],
                        'background',
                    );
                }
                $pageFields['theme_config'] = $effectiveConfig;
            }
            $page->fill($pageFields);

            $legalIds = $payload['legal_ids'] ?? $persistedPage->legals()->pluck('legals.id')->all();
            $page->setRelation('legals', Legal::query()->whereKey($legalIds)->get());

            $links = array_key_exists('link_delta', $payload)
                ? $this->deltaLinks($persistedPage, $user, $payload['link_delta'])
                : $persistedPage->links()->where('is_visible', true)->orderBy('sort_order')->get();

            return view('pages.show', $this->pageViewDataService->viewData(
                $request,
                $page,
                $links,
                true,
                false,
            ))->render();
        });
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $updates
     * @return array<string, mixed>
     */
    private function mergeThemeConfig(array $current, array $updates): array
    {
        $config = array_replace_recursive($current, $updates);

        if (array_key_exists('breakpoints', $updates['avatar'] ?? [])) {
            $config['avatar']['breakpoints'] = $updates['avatar']['breakpoints'];
        }

        return $config;
    }

    /**
     * @param  array<string, mixed>  $delta
     * @return Collection<int, Link>
     */
    private function deltaLinks(Page $page, User $user, array $delta): Collection
    {
        $links = $page
            ->links()
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(function (Link $persisted): array {
                $link = $persisted->replicate();
                $link->id = $persisted->id;
                $link->exists = false;

                return [$link->id => $link];
            });

        foreach ($delta['patches'] ?? [] as $patch) {
            $link = $links->get($patch['id']);
            if ($link !== null) {
                $this->applyDraftLinkAttributes($link, $page, $user, $patch);
            }
        }

        foreach ($delta['deletes'] ?? [] as $id) {
            $links->forget($id);
        }

        foreach ($delta['creates'] ?? [] as $item) {
            $link = $this->newDraftLink($page);
            $this->applyDraftLinkAttributes($link, $page, $user, $item);
            $link->setAttribute('preview_client_key', $item['client_key']);
            $link->exists = false;
            $links->put($item['client_key'], $link);
        }

        if (array_key_exists('order', $delta)) {
            $links = collect($delta['order'])->mapWithKeys(fn (string $key): array => [$key => $links->get($key)]);
        }

        return $links
            ->values()
            ->filter(fn (Link $link): bool => (bool) $link->is_visible)
            ->values()
            ->each(fn (Link $link, int $sortOrder) => $link->sort_order = $sortOrder);
    }

    /** @param array<string, mixed> $attributes */
    private function applyDraftLinkAttributes(Link $link, Page $page, User $user, array $attributes): void
    {
        $link->fill(Arr::except($attributes, ['id', 'client_key', 'thumbnail_asset_key', 'favicon_key']));

        if (array_key_exists('favicon_key', $attributes)) {
            $faviconPath = $attributes['favicon_key'] === null
                ? null
                : $this->temporaryAssets->faviconPath($attributes['favicon_key'], $link->url);
            $link->favicon_path = $faviconPath;
            $link->setAttribute('preview_favicon_path', $faviconPath);
        }
        if (array_key_exists('thumbnail_asset_key', $attributes)) {
            $link->thumbnail_path = $attributes['thumbnail_asset_key'] === null
                ? null
                : $this->temporaryAssets->previewMediaUrl(
                    $page,
                    $user,
                    $attributes['thumbnail_asset_key'],
                    'link-thumbnail',
                );
            $link->setAttribute('preview_thumbnail_url', $link->thumbnail_path);
        }
    }

    private function newDraftLink(Page $page): Link
    {
        return new Link()->forceFill([
            'id' => null,
            'page_id' => $page->id,
            'thumbnail_position' => null,
            'thumbnail_type' => null,
            'favicon_position' => 'top-left',
            'title_position' => 'center',
            'hide_title' => false,
            'is_top' => false,
            'custom_css' => null,
            'design_presets' => null,
            'is_visible' => true,
            'schedule_start' => null,
            'schedule_end' => null,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\QuotaType;
use App\Models\Link;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageContentSaveOperation;
use App\Models\User;
use App\Theming\DesignConfigDefaults;
use App\Theming\ThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use RuntimeException;

class PageContentSaveService
{
    private const DOMAINS = ['profile', 'design', 'support', 'links', 'legal'];

    public function __construct(
        private readonly AccountQuotaService $quotas,
        private readonly TemporaryAssetService $temporaryAssets,
        private readonly ColorService $colors,
        private readonly PageResponseService $pageResponses,
        private readonly FaviconService $favicons,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: int, data?: array<string, mixed>, errors?: array<string, mixed>, message: string}
     */
    public function save(Page $routePage, User $user, string $idempotencyKey, array $payload, Request $request): array
    {
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $previous = PageContentSaveOperation::query()->find($idempotencyKey);
        if ($previous !== null) {
            if (
                $previous->page_id !== $routePage->id
                || $previous->user_id !== $user->id
                || $previous->request_hash !== $hash
            ) {
                return [
                    'status' => 409,
                    'message' => 'Idempotency key was already used for a different request.',
                    'errors' => ['idempotency_key' => ['The idempotency key cannot be reused.']],
                ];
            }

            return [
                'status' => 200,
                'message' => 'Success',
                'data' => $this->pageResponses->filterSnapshot($previous->response, $routePage, $user, $request),
            ];
        }

        $preflightPage = Page::withoutGlobalScopes()->findOrFail($routePage->id);
        $preflightConflicts = $this->conflicts($preflightPage, $payload);
        if ($preflightConflicts !== [] && ! ($payload['force'] ?? false)) {
            return $this->conflictResult($preflightPage, $preflightConflicts);
        }

        if (isset($payload['links']) && $user->can('writeLinks', $routePage)) {
            $this->quotas->transaction($routePage->owner_user_id, fn (User $owner) => $this->quotas->assertGrowth(
                $owner,
                QuotaType::Links,
                \count($payload['links']['items']) - $preflightPage->links()->count(),
            ));
        }

        $savePayload = $payload;
        $faviconPaths = [];
        foreach ($payload['links']['items'] ?? [] as $index => $item) {
            if (! \array_key_exists('favicon_key', $item)) {
                continue;
            }

            if ($item['favicon_key'] === null) {
                $faviconPaths[$index] = null;

                continue;
            }
            $faviconPath = $this->temporaryAssets->faviconPath($item['favicon_key'], $item['url'], true);
            if ($faviconPath === null) {
                throw new RuntimeException('A staged favicon is unavailable.');
            }
            $faviconPaths[$index] = $faviconPath;
        }
        if ($payload['links']['fetch_favicons'] ?? false) {
            $faviconPaths += $this->fetchFavicons($preflightPage, $payload['links']['items']);
        }
        unset($savePayload['links']['fetch_favicons']);

        $this->resolvePageMedia($routePage, $user, $savePayload);
        $newLinkIds = [];
        $thumbnailPaths = [];
        foreach ($payload['links']['items'] ?? [] as $index => $item) {
            $targetId = $item['id'] ?? (string) Str::ulid();
            if (! isset($item['id'])) {
                $newLinkIds[$index] = $targetId;
            }
            if (\array_key_exists('thumbnail_asset_key', $item)) {
                $thumbnailPaths[$index] = $item['thumbnail_asset_key'] === null
                    ? null
                    : $this->requiredMediaPath(
                        $routePage,
                        $user,
                        $item['thumbnail_asset_key'],
                        'link-thumbnail',
                        $targetId,
                    );
            }
        }

        $result = app(ThemeRegistry::class)->lockedAfterRescan(fn (): array => $this->quotas->transaction(
            $routePage->owner_user_id,
            function (User $owner) use (
                $routePage,
                $user,
                $idempotencyKey,
                $savePayload,
                $request,
                $hash,
                $faviconPaths,
                $thumbnailPaths,
                $newLinkIds,
            ): array {
                $previous = PageContentSaveOperation::query()->find($idempotencyKey);

                if ($previous !== null) {
                    if (
                        $previous->page_id !== $routePage->id
                        || $previous->user_id !== $user->id
                        || $previous->request_hash !== $hash
                    ) {
                        return [
                            'status' => 409,
                            'message' => 'Idempotency key was already used for a different request.',
                            'errors' => ['idempotency_key' => ['The idempotency key cannot be reused.']],
                        ];
                    }

                    return [
                        'status' => 200,
                        'message' => 'Success',
                        'data' => $this->pageResponses->filterSnapshot(
                            $previous->response,
                            $routePage,
                            $user,
                            $request,
                        ),
                    ];
                }

                $page = Page::withoutGlobalScopes()->whereKey($routePage->id)->lockForUpdate()->firstOrFail();

                $submittedDomains = $savePayload
                    |> array_keys(...)
                    |> (fn ($x) => array_intersect(self::DOMAINS, $x))
                    |> array_values(...);

                foreach ([
                    $savePayload['profile']['image_path'] ?? null,
                    $savePayload['profile']['og_image_path'] ?? null,
                    $savePayload['design']['background_path'] ?? null,
                    ...array_values($thumbnailPaths),
                ] as $path) {
                    if ($path === null) {
                        continue;
                    }

                    abort_unless(
                        Media::query()
                            ->where('path', $path)
                            ->where('account_owner_id', $page->owner_user_id)
                            ->whereNull('pending_deletion_at')
                            ->exists(),
                        409,
                        'Media is no longer available.',
                    );
                }
                $conflicts = $this->conflicts($page, $savePayload);

                if ($conflicts !== [] && ! ($savePayload['force'] ?? false)) {
                    return $this->conflictResult($page, $conflicts);
                }

                if (isset($savePayload['links']) && $user->can('writeLinks', $page)) {
                    $this->quotas->assertGrowth(
                        $owner,
                        QuotaType::Links,
                        \count($savePayload['links']['items']) - $page->links()->count(),
                    );
                }

                if (isset($savePayload['design'])) {
                    $theme = app(ThemeRegistry::class)->requireAvailable(
                        $savePayload['design']['theme'] ?? $page->theme,
                        'design.theme',
                        $request->getPreferredLanguage(['en', 'de']),
                    );
                    if ($savePayload['design']['reset_to_theme_defaults'] ?? false) {
                        $page->theme_config = DesignConfigDefaults::merge(
                            $page->theme_config ?? [],
                            DesignConfigDefaults::standard($theme),
                        );
                    }
                    unset($savePayload['design']['reset_to_theme_defaults']);
                }

                $originalThemeConfig = $page->theme_config;
                $this->resolveComputedAccent($page, $savePayload);
                foreach ($submittedDomains as $domain) {
                    match ($domain) {
                        'profile' => $this->savePageFields($page, $savePayload['profile']),
                        'design' => $this->saveDesign($page, $savePayload['design']),
                        'support' => $this->savePageFields($page, $savePayload['support']),
                        'links' => $this->saveLinks(
                            $page,
                            $savePayload['links'],
                            $faviconPaths,
                            $thumbnailPaths,
                            $newLinkIds,
                            $user,
                        ),
                        'legal' => $page->legals()->sync($savePayload['legal']['ids']),
                    };

                    $page->{$domain.'_revision'} = (int) $page->{$domain.'_revision'} + 1;
                }

                if (! \in_array('design', $submittedDomains, true) && $page->theme_config !== $originalThemeConfig) {
                    $page->design_revision++;
                }
                $page->save();
                $data = $this->pageResponses->data($page, $user, $request, true);

                PageContentSaveOperation::query()->create([
                    'id' => $idempotencyKey,
                    'page_id' => $page->id,
                    'user_id' => $user->id,
                    'request_hash' => $hash,
                    'response' => $data,
                    'expires_at' => now()->addDays(7),
                ]);

                return ['status' => 200, 'message' => 'Success', 'data' => $data];
            },
        ));

        if ($result['status'] === 200) {
            $this->consumeSubmittedMedia($routePage, $user, $payload);
        }

        return $result;
    }

    /**
     * Icons for new links and changed addresses. A failed lookup never fails the save, but it removes the icon of the
     * site the link pointed to before.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, ?string> keyed by position
     */
    private function fetchFavicons(Page $page, array $items): array
    {
        $savedUrls = $page->links()->pluck('url', 'id');
        $changed = array_filter(array_map(
            static fn (array $item): ?string => (
                \array_key_exists('favicon_key', $item) || $savedUrls->get($item['id'] ?? '') === $item['url']
            ) ? null : $item['url'],
            $items,
        ));
        $icons = $this->favicons->fetchBatch(array_values(array_unique($changed)));

        $paths = [];
        foreach ($changed as $index => $url) {
            $savedUrl = $savedUrls->get($items[$index]['id'] ?? '');
            if ($icons[$url] !== null || $savedUrl === null || FaviconService::hostFor($savedUrl) !== FaviconService::hostFor($url)) {
                $paths[$index] = $icons[$url];
            }
        }

        return $paths;
    }

    /** @param array<string, mixed> $fields */
    private function savePageFields(Page $page, array $fields): void
    {
        $page->fill($fields);
    }

    /** @param array<string, mixed> $fields */
    private function saveDesign(Page $page, array $fields): void
    {
        if (\array_key_exists('theme_config', $fields)) {
            $fields['theme_config'] = DesignConfigDefaults::merge($page->theme_config ?? [], $fields['theme_config'] ?? []);
        }

        $page->fill($fields);
    }

    /**
     * @param  array{forward_utms?: bool, items: array<int, array<string, mixed>>}  $links
     * @param  array<int, ?string>  $faviconPaths
     * @param  array<int, ?string>  $thumbnailPaths
     * @param  array<int, string>  $newLinkIds
     */
    private function saveLinks(
        Page $page,
        array $links,
        array $faviconPaths,
        array $thumbnailPaths,
        array $newLinkIds,
        User $user,
    ): void {
        if (! $user->can('writeLinks', $page)) {
            foreach ($links['items'] as $index => $item) {
                $page->links()->findOrFail($item['id'])->update(['thumbnail_path' => $thumbnailPaths[$index]]);
            }

            return;
        }
        if (\array_key_exists('forward_utms', $links)) {
            $page->forward_utms = $links['forward_utms'];
        }

        $persistedIds = [];

        foreach ($links['items'] as $sortOrder => $item) {
            $id = $item['id'] ?? null;
            $attributes = Arr::except($item, ['id', 'client_key', 'thumbnail_asset_key']);
            unset($attributes['favicon_key']);
            if (\array_key_exists($sortOrder, $faviconPaths)) {
                $attributes['favicon_path'] = $faviconPaths[$sortOrder];
            }
            if (\array_key_exists($sortOrder, $thumbnailPaths)) {
                $attributes['thumbnail_path'] = $thumbnailPaths[$sortOrder];
            }
            $attributes['sort_order'] = $sortOrder;

            if ($id !== null) {
                $link = $page->links()->whereKey($id)->firstOrFail();
                $link->update($attributes);
            } else {
                $link = new Link;
                $link->forceFill(['id' => $newLinkIds[$sortOrder], 'page_id' => $page->id, ...$attributes]);
                $link->save();
            }

            $persistedIds[] = $link->id;
        }

        $page->links()->whereNotIn('id', $persistedIds)->delete();
    }

    /** @return array<string, int> */
    private function revisions(Page $page): array
    {
        return collect(self::DOMAINS)->mapWithKeys(fn (string $domain): array => [
            $domain => (int) $page->{$domain.'_revision'},
        ])->all();
    }

    /** @param array<string, mixed> $payload */
    private function conflicts(Page $page, array $payload): array
    {
        return collect(array_intersect(self::DOMAINS, array_keys($payload)))
            ->filter(
                fn (string $domain): bool => (
                    (int) $payload['revisions'][$domain] !== (int) $page->{$domain.'_revision'}
                ),
            )
            ->values()
            ->all();
    }

    /** @param array<int, string> $conflicts */
    private function conflictResult(Page $page, array $conflicts): array
    {
        return [
            'status' => 409,
            'message' => 'Page content changed while it was being edited.',
            'errors' => [
                'conflicting_domains' => $conflicts,
                'revisions' => $this->revisions($page),
            ],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function resolvePageMedia(Page $page, User $user, array &$payload): void
    {
        if (\array_key_exists('image_asset_key', $payload['profile'] ?? [])) {
            $key = $payload['profile']['image_asset_key'];
            unset($payload['profile']['image_asset_key']);
            $payload['profile']['image_path'] = $key === null
                ? null
                : $this->requiredMediaPath($page, $user, $key, 'profile-image', $page->id);
        }
        if (\array_key_exists('og_image_asset_key', $payload['profile'] ?? [])) {
            $key = $payload['profile']['og_image_asset_key'];
            unset($payload['profile']['og_image_asset_key']);
            $payload['profile']['og_image_path'] = $key === null
                ? null
                : $this->requiredMediaPath($page, $user, $key, 'og-image', $page->id);
        }
        if (\array_key_exists('background_asset_key', $payload['design'] ?? [])) {
            $key = $payload['design']['background_asset_key'];
            unset($payload['design']['background_asset_key']);
            $payload['design']['background_path'] = $key === null
                ? null
                : $this->requiredMediaPath($page, $user, $key, 'background', $page->id);
        }
    }

    private function requiredMediaPath(Page $page, User $user, string $key, string $kind, string $targetId): string
    {
        return
            $this->temporaryAssets->promoteMedia(
                $page,
                $user,
                $key,
                $kind,
                $targetId,
            ) ?? throw new RuntimeException('A staged media asset is unavailable.');
    }

    /** @param array<string, mixed> $payload */
    private function consumeSubmittedMedia(Page $page, User $user, array $payload): void
    {
        $assets = [
            ['key' => $payload['profile']['image_asset_key'] ?? null, 'kind' => 'profile-image'],
            ['key' => $payload['profile']['og_image_asset_key'] ?? null, 'kind' => 'og-image'],
            ['key' => $payload['design']['background_asset_key'] ?? null, 'kind' => 'background'],
        ];
        foreach ($payload['links']['items'] ?? [] as $item) {
            $assets[] = ['key' => $item['thumbnail_asset_key'] ?? null, 'kind' => 'link-thumbnail'];
        }

        foreach ($assets as $asset) {
            if (! \is_string($asset['key'])) {
                continue;
            }

            $this->temporaryAssets->consumeMedia($page, $user, $asset['key'], $asset['kind']);
        }
    }

    /** @param array<string, mixed> $payload */
    private function resolveComputedAccent(Page $page, array &$payload): void
    {
        $profileMediaChanged = \array_key_exists('image_path', $payload['profile'] ?? []);
        $backgroundMediaChanged = \array_key_exists('background_path', $payload['design'] ?? []);
        if (! $profileMediaChanged && ! $backgroundMediaChanged) {
            return;
        }

        $config = DesignConfigDefaults::merge($page->theme_config ?? [], $payload['design']['theme_config'] ?? []);
        if (
            $backgroundMediaChanged
            && $payload['design']['background_path'] !== null
            && ! \array_key_exists('background', $payload['design']['theme_config'] ?? [])
        ) {
            $config['background'] = 'custom';
        }
        $backgroundMode = $config['background'] ?? 'gradient';
        $imagePath = \array_key_exists('image_path', $payload['profile'] ?? [])
            ? $payload['profile']['image_path']
            : $page->image_path;
        $backgroundPath = \array_key_exists('background_path', $payload['design'] ?? [])
            ? $payload['design']['background_path']
            : $page->background_path;
        $accentPath = match ($backgroundMode) {
            'profile_pic' => $imagePath,
            'custom' => $backgroundPath,
            default => null,
        };

        if (\is_string($accentPath)) {
            $config['computed_accent_color'] = $this->colors->computeAccentFromImage($accentPath);
        } else {
            unset($config['computed_accent_color']);
            if (
                $backgroundMode === 'profile_pic'
                && $imagePath === null
                || $backgroundMode === 'custom'
                && $backgroundPath === null
            ) {
                $config['background'] = 'gradient';
            }
        }

        if (isset($payload['design'])) {
            $payload['design']['theme_config'] = $config;
        } else {
            $payload['profile']['theme_config'] = $config;
        }
    }
}

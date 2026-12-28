<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Resources\ThemeResource;
use App\Models\Page;
use App\Models\User;
use App\Theming\Catalog\ThemeCatalog;
use App\Theming\CoreThemes;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Presentation\PresentationMetadata;
use App\Theming\Presentation\RepositoryMetadata;
use App\Theming\Presentation\ThemePresentation;
use App\Theming\Presentation\ThemePresentationCache;
use App\Theming\Theme;
use App\Theming\ThemeRegistry;
use App\Theming\ThemeValidator;
use App\Theming\ValidThemeScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

final readonly class ThemeMarketplaceService
{
    public function __construct(
        private ThemeCatalog $catalog,
        private ThemeStorage $storage,
        private ThemeRegistry $registry,
        private ThemePresentationCache $presentations,
        private ThemePresentation $presentation,
        private RepositoryMetadata $repositories,
    ) {}

    /** @param array{q?:?string,tag?:?string,catalog_origin?:?string,locale?:string} $filters */
    public function listing(User $actor, array $filters = []): array
    {
        return $this->registry->locked(function () use ($actor, $filters): array {
            $state = $this->catalog->read();
            $installed = array_filter(
                $this->registry->withFaulty(),
                static fn (string|int $slug): bool => (
                    \is_string($slug)
                    && \strlen($slug) <= 64
                    && preg_match(ThemeValidator::SLUG_PATTERN, $slug) === 1
                ),
                ARRAY_FILTER_USE_KEY,
            );
            $entriesBySlug = [];
            foreach ($state['catalog']['entries'] ?? [] as $entry) {
                $entriesBySlug[$entry['slug']][] = $entry;
            }
            $slugs = array_unique([...array_keys($entriesBySlug), ...array_keys($installed)]);
            $usage = $this->usageByTheme($actor, array_keys($installed));
            $groups = ['official' => [], 'community' => [], 'local' => []];
            $tags = [];
            $locale = $filters['locale'] ?? 'en';
            $term = PresentationMetadata::tagId(trim($filters['q'] ?? ''));
            $tag = isset($filters['tag']) ? PresentationMetadata::tagId($filters['tag']) : null;
            foreach ($slugs as $slug) {
                $detail = $this->describe(
                    $actor,
                    $slug,
                    $state,
                    $installed[$slug] ?? null,
                    $entriesBySlug[$slug] ?? [],
                    $usage[$slug] ?? null,
                    $locale,
                );
                foreach ($detail['card']['tags'] as $item) {
                    $tags[$item['id']] ??= $item;
                }
                $card = $detail['card'];
                $searchable = PresentationMetadata::tagId(implode(' ', [
                    $detail['name'],
                    $slug,
                    $card['author'] ?? '',
                    $card['summary'] ?? '',
                    ...array_column($card['tags'], 'label'),
                ]));
                if (
                    $term !== ''
                    && ! str_contains($searchable, $term)
                    || $tag !== null
                    && ! \in_array($tag, array_column($card['tags'], 'id'), true)
                    || $detail['origin'] !== 'local'
                    && isset($filters['catalog_origin'])
                    && $detail['origin'] !== $filters['catalog_origin']
                ) {
                    continue;
                }
                if ($detail['installed'] !== null) {
                    unset(
                        $detail['installed']['default_config'],
                        $detail['installed']['reset_config'],
                        $detail['installed']['summary'],
                        $detail['installed']['tags'],
                        $detail['installed']['screenshots'],
                    );
                }
                $groups[$detail['origin']][] = $detail;
            }

            return [
                'catalog' => [
                    'revision' => $state['source_commit'],
                    'last_checked_at' => $state['checked_at'],
                    'last_error' => $state['last_error'],
                    'historical' => $state['historical'],
                ],
                'groups' => $groups,
                'facets' => ['tags' => array_values($tags)],
                'filters' => [
                    'q' => $filters['q'] ?? '',
                    'tag' => $tag,
                    'catalog_origin' => $filters['catalog_origin'] ?? null,
                    'locale' => $locale,
                ],
            ];
        });
    }

    public function detail(User $actor, string $slug, string $locale = 'en'): array
    {
        return $this->registry->locked(function () use ($actor, $slug, $locale): array {
            $this->slug($slug);
            $state = $this->catalog->read();
            $installed = $this->registry->withFaulty()[$slug] ?? null;
            $entries = array_values(array_filter(
                $state['catalog']['entries'] ?? [],
                fn (array $entry): bool => $entry['slug'] === $slug,
            ));
            abort_if($installed === null && $entries === [], 404);
            $usage = $installed !== null ? $this->usageByTheme($actor, [$slug]) : [];

            return $this->describe($actor, $slug, $state, $installed, $entries, $usage[$slug] ?? null, $locale);
        });
    }

    private function describe(
        User $actor,
        string $slug,
        array $state,
        ?Theme $installed,
        array $entries,
        ?array $usage,
        string $locale = 'en',
    ): array {
        $this->slug($slug);
        usort($entries, fn (array $a, array $b): int => $b['theme_version'] <=> $a['theme_version']);
        $fresh = $state['catalog'] !== null && ! $state['historical'] && $state['last_error'] === null;
        $canInstall =
            $actor->canInstallThemes()
            && $installed === null
            && ! file_exists($this->storage->root().'/'.$slug)
            && ! is_link($this->storage->root().'/'.$slug);
        $versions = array_map(static fn (array $entry): array => [
            'theme_version' => $entry['theme_version'],
            'repository_url' => $entry['repository_url'],
            'commit' => $entry['commit'],
            'metadata_available' => \is_array($entry['metadata'] ?? null),
            'license' => $entry['metadata']['license'] ?? null,
            'author' => $entry['metadata']['author'] ?? null,
            'madlink_min_version' => $entry['metadata']['madlink_min_version'] ?? null,
            'compatible' => ThemeCatalog::compatible($entry),
            'preview_gradient' => $entry['metadata']['preview_gradient'] ?? null,
            'preview_image_url' => $entry['metadata']['preview_image_url'] ?? null,
            'can_install' => $canInstall && $fresh && \is_array($entry['files'] ?? null) && ThemeCatalog::compatible($entry),
        ], $entries);
        $installedResource = $installed !== null ? new ThemeResource($installed)->resolve() : null;
        $origin = $installedResource['origin'] ?? $entries[0]['origin'] ?? 'local';

        return [
            'slug' => $slug,
            'name' => $installed->name ?? $entries[0]['name'],
            'origin' => $origin,
            'core' => isset(CoreThemes::REPOSITORIES[$slug]),
            'installed' => $installedResource,
            'installed_valid' => $installed->valid ?? false,
            'versions' => $versions,
            'actions' => [
                'install' => $canInstall,
                'uninstall' => $actor->canUninstallThemes() && $installed !== null && ! isset(CoreThemes::REPOSITORIES[$slug]),
            ],
            'usage' => $usage,
            'card' => $this->card($installed, $entries[0] ?? null, $locale),
        ];
    }

    /** @return array{summary:?string,tags:list<array{id:string,label:string}>,author:?string,repository:array{stars:?int,owner:?string,avatar_url:?string,checked_at:?string}} */
    private function card(?Theme $installed, ?array $entry, string $locale): array
    {
        $raw = $installed !== null ? $this->presentations->installed($installed) : null;
        $summary = $installed !== null ? $raw['summary'] ?? [] : $entry['metadata']['summary'] ?? [];
        $tags = $installed !== null ? $raw['tags'] ?? [] : $entry['metadata']['tags'] ?? [];
        $repositoryUrl = $installed !== null ? $installed->repositoryUrl : $entry['repository_url'] ?? null;

        return [
            'summary' => $summary[$locale] ?? $summary['en'] ?? null,
            'tags' => $tags,
            'author' => $installed !== null ? $installed->author : $entry['metadata']['author'] ?? null,
            'repository' => $repositoryUrl !== null
                ? $this->repositories->read($repositoryUrl)
                : ['stars' => null, 'owner' => null, 'avatar_url' => null, 'checked_at' => null],
        ];
    }

    /** @param array{source:string,theme_version?:int|string,locale:string} $selection */
    public function presentation(string $slug, array $selection): array
    {
        return $this->registry->locked(function () use ($slug, $selection): array {
            $this->slug($slug);
            $installed = $this->registry->withFaulty()[$slug] ?? null;
            if ($selection['source'] === 'installed') {
                abort_if($installed === null, 404);
                $raw = $this->presentations->installed($installed);
                $identity = [
                    'source' => 'installed',
                    'slug' => $slug,
                    'theme_version' => $installed?->themeVersion,
                    'snapshot' => $installed?->revision,
                    'repository_url' => $installed?->repositoryUrl,
                ];
                $name = $installed?->name;
            } else {
                $state = $this->catalog->read();
                $entry = array_find(
                    $state['catalog']['entries'] ?? [],
                    static fn (array $entry): bool => (
                        $entry['slug'] === $slug
                        && $entry['theme_version'] === (int) $selection['theme_version']
                    ),
                );
                abort_if($entry === null, 404);
                $raw = $this->presentations->catalog($entry);
                $identity = [
                    'source' => 'catalog',
                    'slug' => $slug,
                    'theme_version' => $entry['theme_version'],
                    'commit' => $entry['commit'],
                    'repository_url' => $entry['repository_url'],
                ];
                $name = $entry['name'];
            }
            $localized = $this->presentation->localize(
                $raw ?? [
                    'revision' => ThemePresentation::REVISION,
                    'identity' => $identity,
                    'summary' => [],
                    'tags' => [],
                    'gallery' => [],
                    'readmes' => [],
                ],
                $selection['locale'],
                $name,
            );
            $repositoryUrl = $identity['repository_url'];

            return [
                ...$localized,
                'repository' => $repositoryUrl !== null ? $this->repositories->read($repositoryUrl) : null,
            ];
        });
    }

    public function usage(User $actor, string $slug): array
    {
        abort_unless($actor->canInstallThemes() || $actor->canUninstallThemes(), 403);
        $this->slug($slug);

        return $this->usageByTheme($actor, [$slug])[$slug];
    }

    /**
     * @param  list<string>  $slugs
     * @return array<string, array{pages: list<array<string, mixed>>, foreign_usage: bool}>
     */
    private function usageByTheme(User $actor, array $slugs): array
    {
        if ($slugs === [] || ! $actor->canInstallThemes() && ! $actor->canUninstallThemes()) {
            return [];
        }
        $usage = array_fill_keys($slugs, ['pages' => [], 'foreign_usage' => false]);
        $visible = $actor->visiblePages()->whereIn('theme', $slugs)->get(['id', 'title', 'slug', 'theme']);
        foreach ($visible as $page) {
            $attributes = $page->toArray();
            unset($attributes['theme']);
            $usage[$page->theme]['pages'][] = $attributes;
        }
        if ($actor->administersInstance() && ! $actor->isLimitedToTokenPages()) {
            return $usage;
        }

        $foreignThemes = Page::withoutGlobalScope(ValidThemeScope::class)
            ->whereIn('theme', $slugs)
            ->whereNotIn('id', $actor->visiblePages()->select('id'))
            ->distinct()
            ->pluck('theme');
        foreach ($foreignThemes as $slug) {
            $usage[$slug]['foreign_usage'] = true;
        }

        return $usage;
    }

    /** @param array{pages: list<array<string, mixed>>, foreign_usage: bool} $usage */
    private function describeUsage(array $usage): string
    {
        $pages = array_column($usage['pages'], 'slug');

        return ($pages === [] ? '' : \sprintf(' Pages: %d (%s).', \count($pages), implode(', ', \array_slice($pages, 0, 20))))
            .($usage['foreign_usage'] ? ' Pages you cannot see use it too.' : '');
    }

    public function uninstall(string $slug, ?User $actor = null): void
    {
        $this->slug($slug);
        $this->storage->locked(function () use ($slug, $actor): void {
            if ($actor !== null) {
                if (! User::query()->where('is_active', true)->find($actor->id)?->canUninstallThemes()) {
                    throw new AuthorizationException;
                }
            }
            if (isset(CoreThemes::REPOSITORIES[$slug])) {
                throw new RuntimeException('Core themes cannot be uninstalled.');
            }
            if (Page::withoutGlobalScope(ValidThemeScope::class)->where('theme', $slug)->exists()) {
                throw new RuntimeException(
                    'This theme is used by saved pages. Select and save another theme on every page first.'
                        .($actor === null ? '' : $this->describeUsage($this->usageByTheme($actor, [$slug])[$slug])),
                );
            }
            $target = $this->storage->root().'/'.$slug;
            if (! is_dir($target) || is_link($target)) {
                throw new RuntimeException('Installed theme was not found.');
            }
            $trash = $this->storage->internal().'/removed-'.bin2hex(random_bytes(12));
            $metadata = $this->storage->internal().'/installed-'.$slug.'.json';
            $previous = is_file($metadata) ? file_get_contents($metadata) : null;
            if (! rename($target, $trash)) {
                throw new RuntimeException('Cannot remove installed theme.');
            }
            try {
                if (is_file($metadata) && ! unlink($metadata)) {
                    throw new RuntimeException('Cannot remove installation metadata.');
                }
                $this->storage->signal();
            } catch (Throwable $exception) {
                rename($trash, $target);
                if ($previous !== null) {
                    file_put_contents($metadata, $previous);
                }
                throw $exception;
            }
            File::deleteDirectory($trash);
        });
    }

    private function slug(string $slug): void
    {
        abort_unless(\strlen($slug) <= 64 && preg_match(ThemeValidator::SLUG_PATTERN, $slug) === 1, 404);
    }
}

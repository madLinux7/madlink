<?php

declare(strict_types=1);

namespace App\Theming\Catalog;

use App\Theming\CoreThemes;
use App\Theming\Distribution\ThemeRepository;
use App\Theming\ThemeValidator;
use Devium\Toml\Toml;
use RuntimeException;

final class CatalogSchema
{
    public function parse(string $builtin, string $community): array
    {
        $entries = [];
        $seen = [];
        foreach (['official' => $builtin, 'community' => $community] as $origin => $contents) {
            $document = Toml::decode($contents, asArray: true);
            if (($document['schema_version'] ?? null) !== 1) {
                throw new RuntimeException('Invalid catalog schema_version.');
            }
            unset($document['schema_version']);
            foreach ($document as $slug => $theme) {
                if (
                    isset($seen[$slug])
                    || ! is_array($theme)
                    || array_diff(array_keys($theme), ['name', 'repo_url', 'versions']) !== []
                    || ! is_array($theme['versions'] ?? null)
                    || ! array_is_list($theme['versions'])
                    || $theme['versions'] === []
                ) {
                    throw new RuntimeException('Invalid or duplicate catalog theme: '.$slug);
                }
                if ($origin !== 'official' && isset(CoreThemes::REPOSITORIES[$slug])) {
                    throw new RuntimeException('Reserved builtin catalog slug mismatch: '.$slug);
                }
                $seen[$slug] = true;
                foreach ($theme['versions'] as $release) {
                    if (! is_array($release) || array_diff(array_keys($release), ['theme_version', 'commit']) !== []) {
                        throw new RuntimeException('Invalid version declaration.');
                    }
                    $entries[] = [
                        'slug' => $slug,
                        'name' => $theme['name'] ?? null,
                        'repository_url' => $theme['repo_url'] ?? null,
                        'origin' => $origin,
                        'theme_version' => $release['theme_version'] ?? null,
                        'commit' => $release['commit'] ?? null,
                    ];
                }
            }
        }
        foreach (CoreThemes::REPOSITORIES as $slug => $repository) {
            if (! isset($seen[$slug])) {
                throw new RuntimeException('Missing mandatory builtin: '.$slug);
            }
        }

        return $this->validate(['schema_version' => 1, 'entries' => $entries]);
    }

    public function validate(mixed $catalog, ?array $previous = null): array
    {
        if (
            ! is_array($catalog)
            || ($catalog['schema_version'] ?? null) !== 1
            || ! is_array($catalog['entries'] ?? null)
            || ! array_is_list($catalog['entries'])
            || count($catalog['entries']) > 2000
        ) {
            throw new RuntimeException('Invalid theme catalog schema.');
        }
        $seen = [];
        $repositories = [];
        foreach ($catalog['entries'] as $entry) {
            if (
                ! is_array($entry)
                || ! is_string($entry['slug'] ?? null)
                || strlen($entry['slug']) > 64
                || preg_match(ThemeValidator::SLUG_PATTERN, $entry['slug']) !== 1
                || ! is_string($entry['name'] ?? null)
                || trim($entry['name']) === ''
                || strlen($entry['name']) > 200
                || ! is_int($entry['theme_version'] ?? null)
                || $entry['theme_version'] < 1
                || ThemeRepository::parse($entry['repository_url'] ?? null) === null
                || ! is_string($entry['commit'] ?? null)
                || preg_match('/\A[a-f0-9]{40}\z/', $entry['commit']) !== 1
                || ! in_array($entry['origin'] ?? null, ['official', 'community'], true)
            ) {
                throw new RuntimeException('Invalid catalog entry.');
            }
            $slug = $entry['slug'];
            if (
                isset(CoreThemes::REPOSITORIES[$slug])
                && (
                    $entry['repository_url'] !== 'https://github.com/'.CoreThemes::REPOSITORIES[$slug]
                    || $entry['origin'] !== 'official'
                )
            ) {
                throw new RuntimeException('Catalog core theme origin mismatch.');
            }
            $key = $slug.'@'.$entry['theme_version'];
            if (
                isset($seen[$key])
                || isset($repositories[$slug])
                && $repositories[$slug] !== $entry['repository_url']
            ) {
                throw new RuntimeException('Duplicate catalog version or inconsistent repository: '.$key);
            }
            $seen[$key] = $entry;
            $repositories[$slug] = $entry['repository_url'];
        }
        foreach ($previous['entries'] ?? [] as $old) {
            $current = $seen[$old['slug'].'@'.$old['theme_version']] ?? null;
            if (
                $current !== null
                && (
                    $current['commit'] !== $old['commit']
                    || $current['repository_url'] !== $old['repository_url']
                )
            ) {
                throw new RuntimeException('Published catalog version is immutable.');
            }
        }

        return $catalog;
    }
}

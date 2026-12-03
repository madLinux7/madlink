<?php

declare(strict_types=1);

namespace App\Theming\Catalog;

use App\Theming\Assets\ThemePackageSnapshot;
use App\Theming\CoreThemes;
use App\Theming\Distribution\CommitClient;
use App\Theming\Distribution\ThemeStorage;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Theme;
use RuntimeException;

final readonly class ThemeVerification
{
    public function __construct(
        private ThemeCatalog $catalog,
        private ThemeStorage $storage,
    ) {}

    public function status(Theme $theme): array
    {
        return $this->storage->locked(function () use ($theme): array {
            $state = $this->catalog->read();
            $snapshot = ThemePackageSnapshot::capture($theme->path);
            try {
                $manifest = TomlManifest::toArray(TomlManifest::decode($snapshot->files['theme.toml'] ?? ''));
            } catch (RuntimeException) {
                $manifest = [];
            }
            $repository = $manifest['repository_url'] ?? null;
            $version = $manifest['theme_version'] ?? null;
            $entries = array_values(array_filter(
                $state['catalog']['entries'] ?? [],
                fn (array $entry): bool => $entry['slug'] === $theme->slug && $entry['repository_url'] === $repository,
            ));
            $match = array_find($entries, fn (array $entry): bool => $entry['theme_version'] === $version);
            $installation = $this->storage->readJson('installed-'.$theme->slug);
            $inventory = $match['files'] ?? null;

            if (
                $inventory === null
                && $match !== null
                && ($installation['repository_url'] ?? null) === $match['repository_url']
                && ($installation['theme_version'] ?? null) === $match['theme_version']
                && ($installation['commit'] ?? null) === $match['commit']
            ) {
                $inventory = $installation['files'] ?? null;
            }

            $hashes = CommitClient::hashes($snapshot->files);
            $intact = $match !== null && $snapshot->faults === [] && is_array($inventory) && $inventory == $hashes;
            $coreRepository = CoreThemes::REPOSITORIES[$theme->slug] ?? null;
            $origin = $match !== null && $intact ? $match['origin'] : 'local';

            if ($coreRepository !== null && $repository === 'https://github.com/'.$coreRepository) {
                $origin = 'official';
            }

            $modified =
                ! $intact
                && (
                    is_array($inventory)
                    || is_string($installation['revision'] ?? null)
                    && $installation['revision'] !== $snapshot->revision
                );
            $available = null;
            foreach ($entries as $entry) {
                if (
                    ! (
                        is_int($version)
                        && $entry['theme_version'] > $version
                        && (
                            $available === null
                            || $entry['theme_version'] > $available
                        )
                    )
                ) {
                    continue;
                }

                $available = $entry['theme_version'];
            }

            return [
                'origin' => $origin,
                'locally_modified' => $modified,
                'verified' => $intact,
                'verification_status' => $intact ? 'verified' : ($modified ? 'modified' : 'unverified'),
                'checked_at' => $state['checked_at'],
                'verification_historical' => $state['historical'],
                'available_theme_version' => $available,
            ];
        });
    }
}

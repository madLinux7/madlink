<?php

declare(strict_types=1);

namespace App\Theming\Assets;

use App\Theming\Theme;

final class ThemePackage
{
    public function revision(string $path): string
    {
        return ThemePackageSnapshot::capture($path)->revision;
    }

    /** @return list<string> */
    public function validate(string $path): array
    {
        $snapshot = ThemePackageSnapshot::capture($path);

        return array_values(array_unique([
            ...$snapshot->faults,
            ...new ThemeAssetPolicy()->validate($snapshot->files),
        ]));
    }

    /** @return array<string, string> */
    public function assetMap(Theme $theme): array
    {
        if ($theme->revision === null) {
            return [];
        }
        $snapshot = $this->validatedSnapshot($theme, $theme->revision);
        if ($snapshot === null) {
            return [];
        }

        $urls = [];
        foreach ($snapshot->files as $path => $contents) {
            if (! ThemeAssetPolicy::isAssetPath($path)) {
                continue;
            }

            $urls[$path] = route(
                'theme-assets.show',
                ['theme' => $theme->slug, 'revision' => $snapshot->revision, 'path' => $path],
                false,
            );
        }

        return $urls;
    }

    public function read(Theme $theme, string $revision, string $path): ?ThemeAsset
    {
        if (! ThemeAssetPolicy::isAssetPath($path)) {
            return null;
        }
        $snapshot = $this->validatedSnapshot($theme, $revision);
        if ($snapshot === null || ! array_key_exists($path, $snapshot->files)) {
            return null;
        }

        return new ThemeAsset($snapshot->files[$path], ThemeAssetPolicy::contentType($path), $snapshot->revision);
    }

    private function validatedSnapshot(Theme $theme, string $revision): ?ThemePackageSnapshot
    {
        if (
            ! $theme->valid
            || $theme->revision === null
            || preg_match('/\A[a-f0-9]{64}\z/', $revision) !== 1
            || ! hash_equals($theme->revision, $revision)
        ) {
            return null;
        }

        $snapshot = ThemePackageSnapshot::capture($theme->path);
        if (
            $snapshot->faults !== []
            || ! hash_equals($snapshot->revision, $revision)
            || new ThemeAssetPolicy()->validate($snapshot->files) !== []
        ) {
            return null;
        }

        return $snapshot;
    }
}

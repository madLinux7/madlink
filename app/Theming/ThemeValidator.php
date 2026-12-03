<?php

declare(strict_types=1);

namespace App\Theming;

use App\Enums\LinkType;
use App\Theming\Assets\ThemePackage;
use App\Theming\Manifest\ManifestSchema;
use App\Theming\Manifest\TomlManifest;
use App\Theming\Presentation\PresentationMetadata;
use RuntimeException;
use stdClass;

final class ThemeValidator
{
    public const array REQUIRED_FILES = ['theme.blade.php', 'css.blade.php', 'theme.toml'];

    public const string SLUG_PATTERN = '/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/';

    public const array STATIC_ACCENT_VALUES = ['light', 'dark'];

    public const string AVATAR_BORDER_RADIUS_PATTERN = '/\A(?:[0-9]|[1-4][0-9]|50)%\z/';

    public const string AVATAR_BREAKPOINT_CLASS_PATTERN = '/\A[a-zA-Z_][a-zA-Z0-9_-]*\z/';

    public function validate(string $dirPath): Theme
    {
        $faults = [];
        $slug = basename($dirPath);
        $manifest = new stdClass;
        $builtin = $this->isBuiltin($dirPath, $slug);
        if (strlen($slug) > 64 || ! preg_match(self::SLUG_PATTERN, $slug)) {
            $faults[] = 'Invalid slug: use 1–64 lowercase ASCII letters/digits and single hyphens, beginning with a letter (dots are not allowed)';
        }
        if (is_link($dirPath)) {
            $faults[] = 'Theme directory must not be a symbolic link';
        }
        if (file_exists($dirPath.'/theme.json') || is_link($dirPath.'/theme.json')) {
            $faults[] = 'Legacy theme.json is not supported; use only theme.toml.';
        }
        foreach (self::REQUIRED_FILES as $file) {
            if (! is_file($dirPath.'/'.$file) || ! is_readable($dirPath.'/'.$file)) {
                $faults[] = 'Missing or unreadable required file: '.$file;
            } elseif (is_link($dirPath.'/'.$file)) {
                $faults[] = $file.' must not be a symbolic link';
            }
        }
        if (
            is_file($dirPath.'/theme.toml')
            && is_readable($dirPath.'/theme.toml')
            && ! is_link($dirPath.'/theme.toml')
            && ! is_link($dirPath)
        ) {
            try {
                $contents = @file_get_contents($dirPath.'/theme.toml', length: (5 * 1024 * 1024) + 1);
                if ($contents === false || strlen($contents) > (5 * 1024 * 1024)) {
                    throw new RuntimeException('theme.toml is unreadable or exceeds the package per-file limit');
                }
                $manifest = TomlManifest::decode($contents);
                foreach (new ManifestSchema()->faults(
                    $manifest,
                    $slug,
                    $builtin,
                    (string) config('madlink.version'),
                ) as $fault) {
                    $faults[] = 'theme.toml: '.$fault;
                }
            } catch (RuntimeException $exception) {
                $faults[] = 'theme.toml is not a valid TOML table: '.$exception->getMessage();
            }
        }

        $fields = (array) $manifest;
        if ($builtin && ($fields['repository_url'] ?? null) !== 'https://github.com/'.CoreThemes::REPOSITORIES[$slug]) {
            $faults[] = 'Reserved core slug requires its canonical repository_url';
        }
        $string = static fn (string $key): ?string => is_string($fields[$key] ?? null) ? $fields[$key] : null;
        $assets = ['styles' => [], 'scripts' => []];
        if (($fields['assets'] ?? null) instanceof stdClass) {
            foreach (array_keys($assets) as $kind) {
                $paths = $fields['assets']->{$kind} ?? [];
                $assets[$kind] = is_array($paths) ? array_values(array_filter($paths, is_string(...))) : [];
            }
        }
        $package = new ThemePackage;
        $faults = [...$faults, ...$package->validate($dirPath)];

        return new Theme(
            slug: $slug,
            name: $string('name') ?? ucfirst($slug),
            previewGradient: $string('preview_gradient'),
            builtin: $builtin,
            linkType: LinkType::tryFrom($string('link_type') ?? '') ?? LinkType::LinkButton,
            avatarCustomizable: ($fields['avatar_customizable'] ?? null) === true,
            avatarBreakpointClass: $string('avatar_breakpoint_class'),
            defaultConfig: ($fields['default_config'] ?? null) instanceof stdClass
                ? TomlManifest::toArray($fields['default_config'])
                : null,
            viewName: 'themes::'.$slug.'.theme',
            cssViewName: 'themes::'.$slug.'.css',
            path: $dirPath,
            valid: $faults === [],
            faults: $faults,
            staticAccent: $string('static_accent'),
            contractVersion: is_int($fields['contract_version'] ?? null) ? $fields['contract_version'] : null,
            themeVersion: is_int($fields['theme_version'] ?? null) ? $fields['theme_version'] : null,
            madlinkMinVersion: $string('madlink_min_version'),
            requiresAlpine: ($fields['requires_alpine'] ?? null) === true,
            author: $string('author'),
            license: $string('license'),
            repositoryUrl: $string('repository_url'),
            assets: $assets,
            revision: $package->revision($dirPath),
            previewThumbnail: ($fields['preview_thumbnail'] ?? null) === true,
            summary: PresentationMetadata::summary($manifest),
            tags: PresentationMetadata::tags($manifest),
            screenshots: PresentationMetadata::screenshots($manifest),
        );
    }

    private function isBuiltin(string $path, string $slug): bool
    {
        return array_key_exists($slug, CoreThemes::REPOSITORIES);
    }
}

<?php

declare(strict_types=1);

namespace App\Theming\Manifest;

use App\Enums\GradientPreset;
use App\Enums\LinkType;
use App\Rules\GradientCss;
use App\Theming\Assets\ThemeAssetPolicy;
use App\Theming\Distribution\ThemeRepository;
use App\Theming\Presentation\PresentationMetadata;
use App\Theming\ThemeValidator;
use Illuminate\Support\Facades\Validator;
use stdClass;

final class ManifestSchema
{
    public const int CONTRACT_VERSION = 1;

    public const array FIELDS = [
        'slug',
        'name',
        'contract_version',
        'theme_version',
        'madlink_min_version',
        'author',
        'license',
        'repository_url',
        'summary',
        'tags',
        'screenshots',
        'preview_gradient',
        'preview_thumbnail',
        'link_type',
        'avatar_customizable',
        'avatar_breakpoint_class',
        'static_accent',
        'default_config',
        'requires_alpine',
        'assets',
    ];

    /** @return list<string> */
    public function faults(stdClass $manifest, string $slug, bool $builtin, string $applicationVersion): array
    {
        $fields = (array) $manifest;
        $faults = [];
        if (($fields['slug'] ?? null) !== $slug) {
            $faults[] = 'slug does not match directory name';
        }
        if (! $this->displayString($fields['name'] ?? null)) {
            $faults[] = 'name must be a nonempty string of at most 255 characters';
        }
        if (($fields['contract_version'] ?? null) !== self::CONTRACT_VERSION) {
            $faults[] = 'contract_version must be the integer 1';
        }
        if (! is_int($fields['theme_version'] ?? null) || $fields['theme_version'] < 1) {
            $faults[] = 'theme_version must be a positive integer';
        }
        $minimum = SemVersion::parse($fields['madlink_min_version'] ?? null);
        $running = SemVersion::parse($applicationVersion);
        if ($minimum === null) {
            $faults[] = 'madlink_min_version must be a single SemVer minimum version';
        } elseif ($running === null || $running->compare($minimum) < 0) {
            $faults[] = 'madlink_min_version exceeds the running application version';
        }
        foreach (['version', 'madlink_version', 'short'] as $removed) {
            if (! array_key_exists($removed, $fields)) {
                continue;
            }

            $faults[] = $removed.' is no longer supported';
        }
        if (($builtin || array_key_exists('author', $fields)) && ! $this->displayString($fields['author'] ?? null)) {
            $faults[] = 'author must be a nonempty string of at most 255 characters';
        }
        if (
            (
                $builtin
                || array_key_exists('license', $fields)
            )
            && ! SpdxExpression::isValid($fields['license'] ?? null)
        ) {
            $faults[] = 'license must be an SPDX identifier or expression';
        }
        if (array_key_exists('repository_url', $fields) && ThemeRepository::parse($fields['repository_url']) === null) {
            $faults[] = 'repository_url must be a canonical HTTPS repository URL on github.com or codeberg.org';
        }
        $hasGradient = array_key_exists('preview_gradient', $fields);
        $hasThumbnail = array_key_exists('preview_thumbnail', $fields);
        if ($hasGradient === $hasThumbnail) {
            $faults[] = 'Exactly one of preview_gradient or preview_thumbnail must be provided';
        }
        if ($hasGradient && ! $this->previewGradient($fields['preview_gradient'])) {
            $faults[] = 'preview_gradient must be a core gradient preset or safe CSS gradient (at most 1000 characters)';
        }
        if ($hasThumbnail && $fields['preview_thumbnail'] !== true) {
            $faults[] = 'preview_thumbnail must be the boolean true';
        }
        if (! is_string($fields['link_type'] ?? null) || LinkType::tryFrom($fields['link_type']) === null) {
            $faults[] = 'link_type must be link_button or link_tile';
        }
        if (! is_bool($fields['avatar_customizable'] ?? null)) {
            $faults[] = 'avatar_customizable must be a boolean';
        }
        if (array_key_exists('requires_alpine', $fields) && ! is_bool($fields['requires_alpine'])) {
            $faults[] = 'requires_alpine must be a boolean';
        }
        $class = $fields['avatar_breakpoint_class'] ?? null;
        $prefix = $slug;
        if (($fields['avatar_customizable'] ?? false) === true || $class !== null) {
            if (
                ! is_string($class)
                || ! preg_match(ThemeValidator::AVATAR_BREAKPOINT_CLASS_PATTERN, $class)
                || ! str_starts_with($class, $prefix.'-')
            ) {
                $faults[] = 'avatar_breakpoint_class must be a safe single CSS class scoped with '.$prefix.'-';
            }
        }
        if (! in_array($fields['static_accent'] ?? null, [null, ...ThemeValidator::STATIC_ACCENT_VALUES], true)) {
            $faults[] = 'static_accent must be light, dark or null';
        }
        $faults = [
            ...$faults,
            ...DesignConfigRules::manifestFaults(
                $fields['default_config'] ?? null,
                ($fields['avatar_customizable'] ?? false) === true,
            ),
        ];
        if (array_key_exists('assets', $fields)) {
            $faults = [...$faults, ...$this->assetFaults($fields['assets'])];
        }

        return [...$faults, ...PresentationMetadata::faults($manifest)];
    }

    private function previewGradient(mixed $value): bool
    {
        return (
            is_string($value)
            && trim($value) !== ''
            && (
                GradientPreset::tryFrom($value) !== null
                || Validator::make(['preview' => $value], ['preview' => [
                    'required',
                    'string',
                    'max:1000',
                    new GradientCss,
                ]])->passes()
            )
        );
    }

    private function displayString(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= 255;
    }

    /** @return list<string> */
    private function assetFaults(mixed $assets): array
    {
        if (! $assets instanceof stdClass) {
            return ['assets must be a TOML table'];
        }
        $faults = [];
        if (array_diff(array_keys((array) $assets), ['styles', 'scripts']) !== []) {
            $faults[] = 'assets may contain only styles and scripts';
        }
        foreach (['styles' => 'css', 'scripts' => 'js'] as $key => $extension) {
            if (! property_exists($assets, $key)) {
                continue;
            }
            $paths = $assets->{$key};
            if (! is_array($paths)) {
                $faults[] = 'assets.'.$key.' must be a TOML array';

                continue;
            }
            $seen = [];
            foreach ($paths as $index => $path) {
                if (
                    ! is_string($path)
                    || ! ThemeAssetPolicy::isAssetPath($path)
                    || pathinfo($path, PATHINFO_EXTENSION) !== $extension
                ) {
                    $faults[] =
                        'assets.'.$key.'.'.$index.' must be a package-relative '.$extension.' path under assets/';
                } elseif (in_array($path, $seen, true)) {
                    $faults[] = 'assets.'.$key.'.'.$index.' must be unique';
                } else {
                    $seen[] = $path;
                }
            }
        }

        return $faults;
    }
}

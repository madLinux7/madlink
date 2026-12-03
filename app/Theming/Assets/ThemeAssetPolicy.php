<?php

declare(strict_types=1);

namespace App\Theming\Assets;

use App\Theming\Manifest\TomlManifest;
use App\Theming\Presentation\PresentationImage;
use finfo;
use RuntimeException;
use stdClass;

final class ThemeAssetPolicy
{
    private const CONTENT_TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'woff2' => 'font/woff2',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
    ];

    /**
     * @param  array<string, string>  $files
     * @return list<string>
     */
    public function validate(array $files): array
    {
        $faults = [];
        $presentationImages = [];
        foreach ($files as $path => $bytes) {
            if (! str_starts_with($path, 'assets/') && ! PresentationImage::isRootPath($path)) {
                continue;
            }
            if (! self::isAssetPath($path) && ! PresentationImage::isRootPath($path)) {
                $faults[] = $path.': unsupported asset path or file type.';

                continue;
            }
            if (! $this->hasMatchingContent($path, $bytes)) {
                $faults[] = $path.': content does not match its permitted asset type.';

                continue;
            }
            if (PresentationImage::isRootPath($path)) {
                $presentationImages[$path] = PresentationImage::mime($path, $bytes) !== null;
                if (! $presentationImages[$path]) {
                    $faults[] = $path.': presentation image exceeds its byte or dimension limits.';
                }
            }
            if (str_ends_with($path, '.css') && ! new ThemeCssPolicy()->isSafe($bytes, $path, $files)) {
                $faults[] = $path.': CSS resources must resolve to safe assets within this package.';
            }
        }

        try {
            $manifest = TomlManifest::decode($files['theme.toml'] ?? '');
        } catch (RuntimeException $exception) {
            return [...$faults, 'theme.toml: '.$exception->getMessage()];
        }
        if (
            ($manifest->preview_thumbnail ?? false) === true
            && count(array_filter(array_keys($files), self::isThumbnailPath(...))) !== 1
        ) {
            $faults[] = 'theme.toml: preview_thumbnail requires exactly one thumbnail.jpg/png/webp/gif image in the theme root.';
        }
        foreach (is_array($manifest->screenshots ?? null) ? $manifest->screenshots : [] as $path) {
            if (
                ! (
                    ! is_string($path)
                    || ! PresentationImage::isRootPath($path)
                    || ! ($presentationImages[$path] ?? false)
                )
            ) {
                continue;
            }

            $faults[] =
                'theme.toml: screenshot '
                .(is_string($path) ? $path : '(invalid)')
                .' must reference an existing repo-root image.';
        }

        return [...$faults, ...$this->manifestAssets($files, $manifest)];
    }

    /**
     * @param  array<string, string>  $files
     * @return list<string>
     */
    private function manifestAssets(array $files, stdClass $manifest): array
    {
        if (! property_exists($manifest, 'assets')) {
            return [];
        }
        if (! $manifest->assets instanceof stdClass) {
            return ['theme.toml: assets must be an object.'];
        }
        $faults = [];
        foreach (['styles' => 'css', 'scripts' => 'js'] as $kind => $extension) {
            $paths = $manifest->assets->{$kind} ?? [];
            if (! is_array($paths) || ! array_is_list($paths)) {
                $faults[] = 'theme.toml: assets.'.$kind.' must be a list.';

                continue;
            }
            foreach ($paths as $path) {
                if (
                    ! (
                        ! is_string($path)
                        || ! self::isAssetPath($path)
                        || pathinfo($path, PATHINFO_EXTENSION) !== $extension
                        || ! array_key_exists($path, $files)
                    )
                ) {
                    continue;
                }

                $faults[] = 'theme.toml: assets.'.$kind.' must reference existing assets/*.'.$extension.' files.';
            }
        }

        return $faults;
    }

    public static function isThumbnailPath(string $path): bool
    {
        return preg_match('/\Athumbnail\.(?:jpg|png|webp|gif)\z/', $path) === 1;
    }

    public static function isAssetPath(string $path): bool
    {
        if (self::isThumbnailPath($path)) {
            return true;
        }

        if (
            ! str_starts_with($path, 'assets/')
            || preg_match('/\Aassets\/(?:[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\z/', $path) !== 1
        ) {
            return false;
        }

        return array_key_exists(pathinfo($path, PATHINFO_EXTENSION), self::CONTENT_TYPES);
    }

    public static function contentType(string $path): string
    {
        return self::CONTENT_TYPES[pathinfo($path, PATHINFO_EXTENSION)];
    }

    private function hasMatchingContent(string $path, string $bytes): bool
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $mime = new finfo(FILEINFO_MIME_TYPE)->buffer($bytes);
        if (in_array($extension, ['css', 'js'], true)) {
            return (
                mb_check_encoding($bytes, 'UTF-8')
                && preg_match('/[\x00-\x08\x0b\x0e-\x1f\x7f]/', $bytes) !== 1
                && (
                    $bytes === ''
                    || in_array(
                        $mime,
                        [
                            'text/plain',
                            'text/css',
                            'text/javascript',
                            'application/javascript',
                            'application/x-javascript',
                        ],
                        true,
                    )
                )
            );
        }
        if ($extension === 'svg') {
            return (
                in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain'], true)
                && new ThemeSvgPolicy()->isSafe($bytes)
            );
        }
        if (in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true)) {
            $image = @getimagesizefromstring($bytes);

            return (
                $image !== false
                && ($image['mime'] ?? null) === self::contentType($path)
                && $mime === self::contentType($path)
            );
        }
        if ($extension === 'woff2') {
            return (
                in_array($mime, ['font/woff2', 'application/font-woff', 'application/x-font-woff'], true)
                && strlen($bytes) >= 48
                && substr($bytes, 0, 4) === 'wOF2'
                && unpack('Nlength', substr($bytes, 8, 4))['length'] === strlen($bytes)
            );
        }
        if ($extension === 'mp4') {
            return $mime === 'video/mp4' && strlen($bytes) >= 16 && substr($bytes, 4, 4) === 'ftyp';
        }

        return $extension === 'webm' && $mime === 'video/webm' && str_starts_with($bytes, "\x1a\x45\xdf\xa3");
    }
}

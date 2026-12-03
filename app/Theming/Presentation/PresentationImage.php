<?php

declare(strict_types=1);

namespace App\Theming\Presentation;

use App\Theming\Assets\ThemeAssetPolicy;
use finfo;

final class PresentationImage
{
    public const int MAX_BYTES = 2 * 1024 * 1024;

    public static function isRootPath(string $path): bool
    {
        return preg_match('/\A[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.(?:jpg|jpeg|png|webp|gif)\z/', $path) === 1;
    }

    public static function isPackagePath(string $path): bool
    {
        return (
            self::isRootPath($path)
            || preg_match(
                '/\Aassets\/(?:[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\/)*[a-zA-Z0-9_-][a-zA-Z0-9_.-]*\.(?:jpg|jpeg|png|webp|gif)\z/',
                $path,
            ) === 1
        );
    }

    public static function mime(string $path, string $bytes): ?string
    {
        if (! self::isPackagePath($path) || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }
        $expected = ThemeAssetPolicy::contentType($path);
        $image = @getimagesizefromstring($bytes);
        if (
            $image === false
            || ($image['mime'] ?? null) !== $expected
            || $image[0] > 4096
            || $image[1] > 4096
            || new finfo(FILEINFO_MIME_TYPE)->buffer($bytes) !== $expected
        ) {
            return null;
        }

        return $expected;
    }
}

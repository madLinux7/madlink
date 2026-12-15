<?php

declare(strict_types=1);

namespace App\Enums;

enum UploadMediaType: string
{
    case Gif = 'image/gif';
    case Jpeg = 'image/jpeg';
    case Mp4 = 'video/mp4';
    case Png = 'image/png';
    case Svg = 'image/svg+xml';
    case Webm = 'video/webm';
    case Webp = 'image/webp';

    /**
     * Sanitized SVG keeps inline styles and same-origin URLs, so an opened file must not act on the origin;
     * `img-src data:` keeps the embedded raster images the sanitizer leaves in place.
     *
     * @return array<string, string>
     */
    public static function sandboxHeaders(string $mimeType): array
    {
        return $mimeType === self::Svg->value
            ? ['Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox"]
            : [];
    }

    public function extension(): string
    {
        return match ($this) {
            self::Gif => 'gif',
            self::Jpeg => 'jpg',
            self::Mp4 => 'mp4',
            self::Png => 'png',
            self::Svg => 'svg',
            self::Webm => 'webm',
            self::Webp => 'webp',
        };
    }
}

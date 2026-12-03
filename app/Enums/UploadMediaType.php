<?php

declare(strict_types=1);

namespace App\Enums;

enum UploadMediaType: string
{
    case Gif = 'image/gif';
    case Jpeg = 'image/jpeg';
    case Mp4 = 'video/mp4';
    case Png = 'image/png';
    case Webm = 'video/webm';
    case Webp = 'image/webp';

    public function extension(): string
    {
        return match ($this) {
            self::Gif => 'gif',
            self::Jpeg => 'jpg',
            self::Mp4 => 'mp4',
            self::Png => 'png',
            self::Webm => 'webm',
            self::Webp => 'webp',
        };
    }
}

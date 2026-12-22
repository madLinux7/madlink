<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MediaLimitsService
{
    public const int DEFAULT_MAX_IMAGE_DIMENSION = 2560;

    public const int DEFAULT_MAX_MEDIA_SIZE = 52_428_800;

    /** An interlaced image is decoded in memory as a whole, however small its file is. Fits 108 MP phone photos. */
    public const int MAX_SOURCE_PIXELS = 120_000_000;

    public function maxImageDimension(): int
    {
        return (int) (DB::table('global_settings')->where('key', 'max_image_dimension')->value('value')
            ?? self::DEFAULT_MAX_IMAGE_DIMENSION);
    }

    public function maxMediaSize(): int
    {
        return (int) (DB::table('global_settings')->where('key', 'max_media_size')->value('value')
            ?? self::DEFAULT_MAX_MEDIA_SIZE);
    }

    /** @return array{max_image_dimension: int, max_media_size: int} */
    public function snapshot(): array
    {
        return [
            'max_image_dimension' => $this->maxImageDimension(),
            'max_media_size' => $this->maxMediaSize(),
        ];
    }

    public function transportMaximum(): int
    {
        $upload = ini_parse_quantity((string) \ini_get('upload_max_filesize'));
        $post = ini_parse_quantity((string) \ini_get('post_max_size'));

        // Leave room for multipart headers and the other upload form fields.
        return min($upload > 0 ? $upload : PHP_INT_MAX, $post > 0 ? max(0, $post - 1_048_576) : PHP_INT_MAX);
    }
}

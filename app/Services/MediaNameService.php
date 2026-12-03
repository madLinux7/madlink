<?php

declare(strict_types=1);

namespace App\Services;

class MediaNameService
{
    public static function fromUploadFilename(string $filename): string
    {
        $position = strrpos($filename, '.');

        return $position === false || $position === 0 ? $filename : substr($filename, 0, $position);
    }
}

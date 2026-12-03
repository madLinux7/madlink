<?php

declare(strict_types=1);

namespace App\Enums;

enum MediaCategory: string
{
    case ProfileImage = 'profile-image';
    case Background = 'background';
    case LinkThumbnail = 'link-thumbnail';
    case OgImage = 'og-image';
    case Multiple = 'multiple';
    case Unused = 'unused';

    public static function normalize(string $kind): string
    {
        return $kind === 'profile-background' ? 'background' : $kind;
    }

    /** @param iterable<string> $kinds */
    public static function classify(iterable $kinds): string
    {
        $normalized = collect($kinds)->map(self::normalize(...))->unique();

        return $normalized->count() > 1 ? self::Multiple->value : $normalized->first() ?? self::Unused->value;
    }
}

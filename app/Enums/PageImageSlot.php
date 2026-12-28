<?php

declare(strict_types=1);

namespace App\Enums;

/** The places of a page that show an image. */
enum PageImageSlot: string
{
    case ProfileImage = 'profile-image';
    case ShareImage = 'og-image';
    case Background = 'background';
    case LinkThumbnail = 'link-thumbnail';

    /** The part of the page content the image belongs to, whose version a change raises. */
    public function area(): string
    {
        return match ($this) {
            self::ProfileImage, self::ShareImage => 'profile',
            self::Background => 'design',
            self::LinkThumbnail => 'links',
        };
    }

    /** The content save field that takes the key of a staged file, or null to empty the place. */
    public function assetField(): string
    {
        return match ($this) {
            self::ProfileImage => 'image_asset_key',
            self::ShareImage => 'og_image_asset_key',
            self::Background => 'background_asset_key',
            self::LinkThumbnail => 'thumbnail_asset_key',
        };
    }
}

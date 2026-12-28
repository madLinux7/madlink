<?php

declare(strict_types=1);

namespace App\Enums;

enum ApiErrorCode: string
{
    case ThemeUpdateConflict = 'theme_update_conflict';
    case ThemeUpdateFailed = 'theme_update_failed';
    case MediaTransportLimit = 'media_transport_limit';
    case InvalidMediaUpload = 'invalid_media_upload';
    case MediaTooLarge = 'media_too_large';
    case UnsuitableLibraryFile = 'unsuitable_library_file';
    case ProfileImageDimensions = 'profile_image_dimensions';
    case ImageTooLarge = 'image_too_large';
    case InvalidImageDimension = 'invalid_image_dimension';
    case InvalidMediaSize = 'invalid_media_size';
    case InvalidSettings = 'invalid_settings';

    /**
     * The reason in words for clients without own texts. The dashboard translates the codes itself.
     *
     * @param  array<string, int>  $params
     */
    public function explanation(array $params): string
    {
        return match ($this) {
            self::ThemeUpdateConflict => 'The theme or the catalog changed since it was read, or the theme has local changes.',
            self::ThemeUpdateFailed => 'The theme could not be updated.',
            self::MediaTransportLimit => "The server accepts at most {$params['max_bytes']} bytes per file.",
            self::InvalidMediaUpload => 'The file is damaged, or its type is not accepted here.',
            self::MediaTooLarge => "The file is too large. At most {$params['max_bytes']} bytes are allowed.",
            self::UnsuitableLibraryFile => 'This library file has a type that is not accepted here.',
            self::ProfileImageDimensions => "A profile image has to be square and at least {$params['min']} pixels wide. This image has {$params['width']} x {$params['height']} pixels. Ask the user how to crop it.",
            self::ImageTooLarge => "The image has too many pixels. At most {$params['max_megapixels']} megapixels are allowed.",
            self::InvalidImageDimension => "The value has to be between {$params['min']} and {$params['max']}.",
            self::InvalidMediaSize => 'The value has to be a whole number of bytes above 0.',
            self::InvalidSettings => 'The value is not accepted.',
        };
    }
}

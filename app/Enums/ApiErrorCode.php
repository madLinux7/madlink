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
}

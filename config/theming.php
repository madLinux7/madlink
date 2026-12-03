<?php

declare(strict_types=1);

$catalogTimezone = env('TIMEZONE');

return [
    /*
    |--------------------------------------------------------------------------
    | Themes directory
    |--------------------------------------------------------------------------
    | Absolute path to the shared directory holding both built-in and
    | custom theme folders. Each subdirectory must contain theme.blade.php,
    | css.blade.php and theme.toml. Used by ThemeRegistry.
    */

    'path' => base_path('themes'),

    'update_apply_mode' => env('THEME_UPDATE_APPLY_MODE', 'manual'),

    'catalog_timezone' => $catalogTimezone === null || $catalogTimezone === '' ? 'UTC' : $catalogTimezone,

    'presentation_media_max_bytes' => (int) env('THEME_PRESENTATION_MEDIA_MAX_BYTES', 512 * 1024 * 1024),

    // Content hashes refresh persistent workers without relying on filesystem mtimes.
    'checker' => env('MADLINK_THEME_CHECKER', false),

    'watch' => env('APP_ENV', 'production') === 'local',
];

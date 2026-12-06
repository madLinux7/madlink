<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Link Import
    |--------------------------------------------------------------------------
    |
    | Enables link import from Linktree and Beacons. Import is offered only
    | when this is true and the Chromium binary below exists. The Docker image
    | built with FEATURE_SCRAPER=true (the "-scraper" variant) sets both.
    |
    */
    'enabled' => env('FEATURE_SCRAPER', false),

    /*
    |--------------------------------------------------------------------------
    | Chromium Binary Path
    |--------------------------------------------------------------------------
    |
    | Path to the Chromium or Chrome binary used by the headless fetcher
    | when static HTTP requests are blocked by bot detection (e.g. Cloudflare).
    | The theme checker reads the same value for its browser checks.
    |
    */
    'chromium_path' => env('SCRAPER_CHROMIUM_PATH', 'chromium-browser'),

];

<?php

return [
    /*
     * Paths that will have CORS headers applied.
     * api/* and build/* are needed because the preview iframe loads
     * via the Vite dev proxy (:5173) while assets originate from :8080.
     */
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'build/*', 'fonts/*', 'storage/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,
];

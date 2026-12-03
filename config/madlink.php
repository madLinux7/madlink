<?php

declare(strict_types=1);

return [
    'version' => '0.1.0',
    // Reload cached configuration and Octane workers after changing these defaults.
    'quotas' => [
        'pages' => (int) env('MADLINK_DEFAULT_MAX_PAGES', 3),
        'links' => (int) env('MADLINK_DEFAULT_MAX_LINKS', 100),
        'storage_bytes' => (int) env('MADLINK_DEFAULT_STORAGE_LIMIT_BYTES', 524288000),
        'employees' => (int) env('MADLINK_DEFAULT_MAX_EMPLOYEES', 3),
    ],
    'name' => env('APP_NAME', 'madlink'),
    'min_image_dimension' => 200,
    'upload_path' => env('MADLINK_UPLOAD_PATH', 'uploads'),
    'favicon_cache_days' => 30,
    // Long-term retention for daily aggregate analytics rows. Raw events are
    // purged daily by AggregateAnalytics regardless. null disables pruning.
    'analytics_retention_days' => env('ANALYTICS_RETENTION_DAYS') !== null
        ? (int) env('ANALYTICS_RETENTION_DAYS')
        : 400,
    'audit_retention_days' => (int) env('AUDIT_RETENTION_DAYS', 400),
];

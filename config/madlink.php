<?php

declare(strict_types=1);

// A retention period is a whole number of days >= 1, or null to keep the data.
// Anything else stops the boot instead of reaching a DELETE.
$retentionDays = static function (string $key): ?int {
    $value = env($key, 400);
    if ($value === null) {
        return null;
    }
    // env() turns "true" into a bool, which FILTER_VALIDATE_INT would read as 1 day.
    $days = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]);

    // The upper bound keeps the cutoff date from overflowing into the future, which would prune current rows.
    return $days ?: throw new InvalidArgumentException("{$key} must be 1 to 36500 days or null.");
};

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
    // Limits for an uploaded SVG. The sanitizer is built into the image, where the application cannot replace it.
    'svg' => [
        'binary' => '/usr/local/bin/svg-hush',
        'max_input_bytes' => 1_048_576,
        'max_depth' => 64,
        'max_output_bytes' => 2_097_152,
        // Applies to the sanitizer and to every vips call that reads an SVG.
        'timeout_seconds' => 5,
        'render_dimension' => 2048,
    ],
    // Long-term retention for daily aggregate analytics rows. Raw events are
    // purged daily by AggregateAnalytics regardless. null disables pruning.
    'analytics_retention_days' => $retentionDays('ANALYTICS_RETENTION_DAYS'),
    'audit_retention_days' => $retentionDays('AUDIT_RETENTION_DAYS'),
];

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// Clear expired resets every 15 minutes
Schedule::command('auth:clear-resets')->everyFifteenMinutes();

// Theme update checks, temporary asset sweeps and expired recovery enrollment cleanup every hour
Schedule::command('themes:check-updates')->hourly()->withoutOverlapping()->runInBackground();
Schedule::command('temporary-assets:sweep --limit=500')->hourly()->withoutOverlapping();
Schedule::call(fn () => DB::table('recovery_enrollments')->where('expires_at', '<=', now())->delete())->hourly();

// Aggregate raw analytics events into daily summaries and purge old data at 3am daily
Schedule::command('analytics:aggregate')->dailyAt('03:00');
Schedule::command('eu-attribution:prune')->dailyAt('03:00')->withoutOverlapping();

// Download a newer GeoIP country database when the provider has published one, daily at 3am
Schedule::command('app:download-geoip')->dailyAt('03:00')->withoutOverlapping();

// Prune security audit logs older than [madlink.audit_retention_days] daily at 4:30am
Schedule::command('audit:prune')->dailyAt('04:30')->withoutOverlapping();

// Prune long-term daily aggregates (and stray raw events) past retention window
Schedule::command('analytics:prune')->weekly()->sundays()->at('04:00');

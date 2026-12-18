#!/bin/sh
set -e

RUNTIME_USER="${CONTAINER_RUNTIME_USER:-www-data}"

export MADLINK_PHP_UPLOAD_MAX_FILESIZE="${MADLINK_PHP_UPLOAD_MAX_FILESIZE:-64M}"
export MADLINK_PHP_POST_MAX_SIZE="${MADLINK_PHP_POST_MAX_SIZE:-65M}"
cp /app/docker/php-upload-limits.ini /usr/local/etc/php/conf.d/zz-madlink-upload-limits.ini

if [ "$APP_ENV" != "local" ]; then
    # Keep trailing newlines in a quoted raw key through shell command substitution.
    APP_KEY=$(php /app/docker/initialize-app-key.php /run/madlink.env && printf '.')
    export APP_KEY="${APP_KEY%.}"

    if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ] && [ -z "${DB_DATABASE:-}" ] && [ -z "${DB_URL:-}" ]; then
        export DB_DATABASE=/data/database.sqlite
    fi
fi

# Initialize SQLite if not exists
if [ ! -f /data/database.sqlite ]; then
    touch /data/database.sqlite
fi

# Ensure data directories exist
mkdir -p /data/uploads /data/geoip /data/private /app/themes
chown "$RUNTIME_USER" /app/themes
chown -R "$RUNTIME_USER" /data

# Docker build contexts intentionally exclude local Laravel runtime files.
mkdir -p \
    /app/storage/framework/cache/data \
    /app/storage/framework/sessions \
    /app/storage/framework/testing \
    /app/storage/framework/views \
    /app/storage/logs
chown -R "$RUNTIME_USER" /app/storage /config

# Symlink storage
if [ "$APP_ENV" != "local" ]; then
    export MADLINK_PRIVATE_STORAGE_PATH=/data/private
fi
if [ "$APP_ENV" != "local" ] || [ ! -d /app/storage/app/public/uploads ]; then
    ln -sfn /data/uploads /app/storage/app/public/uploads
fi
ln -sfn /app/storage/app/public /app/public/storage

# Discard stale cached configuration before any Artisan boot.
su-exec "$RUNTIME_USER" php artisan config:clear
su-exec "$RUNTIME_USER" php artisan dashboard:check-availability --validate --no-interaction

MADLINK_DASHBOARD_INSTANCE=$(php -r 'echo bin2hex(random_bytes(16));')
export MADLINK_DASHBOARD_INSTANCE

# Test mail before any theme registry resolution. Failure never blocks startup.
su-exec "$RUNTIME_USER" php artisan mail:test-connection --no-interaction || true

# Required themes are installed atomically before migrations or view compilation.
su-exec "$RUNTIME_USER" php artisan themes:check-updates --startup --no-interaction

# Install or refresh the GeoIP database when the provider has a newer one. Failure never blocks startup.
su-exec "$RUNTIME_USER" php artisan app:download-geoip --no-interaction || true

# Run migrations
su-exec "$RUNTIME_USER" php artisan migrate --force

# Page views print stored CSS, so rows are sanitized again whenever the sanitizer changed.
su-exec "$RUNTIME_USER" php artisan css:resanitize --no-interaction

# Scan themes (logs faulty themes; never blocks startup — exit 0 unless --strict)
su-exec "$RUNTIME_USER" php artisan themes:scan || true

if [ "$APP_ENV" != "local" ]; then
    # Cache config & routes for production
    su-exec "$RUNTIME_USER" php artisan config:cache
    su-exec "$RUNTIME_USER" php artisan route:cache
    su-exec "$RUNTIME_USER" php artisan view:cache
else
    # Clear caches in local dev so they don't interfere with testing
    su-exec "$RUNTIME_USER" php artisan optimize:clear
fi

# No scheduler runs yet, so an overlap mutex still in the cache belongs to a task the last stop killed.
su-exec "$RUNTIME_USER" php artisan schedule:clear-cache --no-interaction

# Keep scheduler ticks aligned to minute boundaries, even while earlier tasks run.
su-exec "$RUNTIME_USER" php artisan schedule:work --no-interaction &

# The standalone proxy starts only after the local health check passes.
su-exec "$RUNTIME_USER" php artisan dashboard:check-availability --no-interaction &

# Start FrankenPHP with Octane
exec su-exec "$RUNTIME_USER" php artisan octane:frankenphp --host=0.0.0.0 --port=8080 --caddyfile=/app/docker/octane.Caddyfile

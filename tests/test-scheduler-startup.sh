#!/usr/bin/env bash
set -Eeuo pipefail

repo=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
mkdir "$scratch/bin"
export SCHEDULER_STARTUP_TRACE="$scratch/trace"

# Stub filesystem preparation and Artisan so the real entrypoint cannot touch app data.
for command in cp touch mkdir chown ln; do
    printf '#!/bin/sh\nexit 0\n' > "$scratch/bin/$command"
    chmod +x "$scratch/bin/$command"
done
cat > "$scratch/bin/su-exec" <<'STUB'
#!/bin/sh
printf '%s\n' "$*" >> "$SCHEDULER_STARTUP_TRACE"
case "$*" in
    *'app:download-geoip'*)
        exit 1
        ;;
    *'schedule:work'*)
        attempt=0
        until grep -q 'octane:frankenphp' "$SCHEDULER_STARTUP_TRACE"; do
            attempt=$((attempt + 1))
            [ "$attempt" -lt 100 ] || exit 1
            sleep 0.01
        done
        printf 'done\n' > "$SCHEDULER_STARTUP_TRACE.worker-done"
        ;;
    *'octane:frankenphp'*)
        attempt=0
        until [ -f "$SCHEDULER_STARTUP_TRACE.worker-done" ]; do
            attempt=$((attempt + 1))
            [ "$attempt" -lt 100 ] || exit 1
            sleep 0.01
        done
        ;;
esac
STUB
chmod +x "$scratch/bin/su-exec"

PATH="$scratch/bin:$PATH" APP_ENV=local CONTAINER_RUNTIME_USER=1234:1234 \
    MAXMIND_LICENSE_KEY= sh "$repo/docker/entrypoint.sh"

# The GeoIP check runs on every start, whether or not a database is installed, and its failure does not stop startup.
if grep -q 'country.mmdb' "$repo/docker/entrypoint.sh"; then exit 1; fi
[[ $(grep -c '^1234:1234 php artisan app:download-geoip --no-interaction$' "$SCHEDULER_STARTUP_TRACE") == 1 ]]
geoip_line=$(grep -n 'app:download-geoip' "$SCHEDULER_STARTUP_TRACE" | cut -d: -f1)
migrate_line=$(grep -n 'migrate --force' "$SCHEDULER_STARTUP_TRACE" | cut -d: -f1)
[[ "$geoip_line" -lt "$migrate_line" ]]
[[ $(grep -c '^1234:1234 php artisan schedule:work --no-interaction$' "$SCHEDULER_STARTUP_TRACE") == 1 ]]
[[ $(grep -c '^1234:1234 php artisan octane:frankenphp ' "$SCHEDULER_STARTUP_TRACE") == 1 ]]
! grep -q 'schedule:run' "$SCHEDULER_STARTUP_TRACE"
cache_line=$(grep -n 'optimize:clear' "$SCHEDULER_STARTUP_TRACE" | cut -d: -f1)
worker_line=$(grep -n 'schedule:work' "$SCHEDULER_STARTUP_TRACE" | cut -d: -f1)
[[ "$cache_line" -lt "$worker_line" ]]
printf 'Scheduler startup regression passed.\n'

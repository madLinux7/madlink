#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

usage() {
    cat <<'HELP'
Usage: tests/seed-container.sh [-d DIRECTORY] [--rm]

Build an isolated madlink container from this checkout, copy
database/backup_database.sqlite and local media/themes, then capture the
dashboard routes and dialogs with headless Chromium. Theme previews use only
the first database page, in desktop and mobile mode; public pages are not visited.

  -d DIRECTORY  Isolation directory (default: /tmp/madlink-isolated)
  --rm          Remove this container, its anonymous volumes and DIRECTORY;
                keep repository screenshots. Does not build or capture anything.
  -h, --help    Show this help

Requires Docker, dex, Python 3, Node.js 22+ and Chromium (CHROMIUM_BIN override).
Screenshots and coverage manifests go to light-mode and dark-mode directories
under tests/seed-container-screenshots/run-*.
The container binds an automatically assigned localhost port and stays running.
Each run keeps its own data; rerunning replaces only this directory's container.
Credentials and logs stay inside DIRECTORY. The source database is never opened
for writing. No host .env is copied, no mail is sent, and no scheduler is started.
HELP
}

fail() { printf 'Error: %s\n' "$*" >&2; exit 1; }
repo=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
destination=/tmp/madlink-isolated
remove=0
while (($#)); do
    case "$1" in
        -h|--help) usage; exit 0 ;;
        --rm) remove=1; shift ;;
        -d) [[ $# -ge 2 && -n $2 && $2 != -* ]] || fail '-d needs a directory.'; destination=$2; shift 2 ;;
        *) fail "Unknown argument: $1" ;;
    esac
done

destination=$(realpath -m -- "$destination")
[[ $destination != / && $destination != "$repo" && $destination != "$repo/"* && $repo != "$destination/"* ]] \
    || fail 'The isolation directory must be outside the checkout and cannot be its parent.'
[[ $destination != *$'\n'* && $destination != *,* ]] || fail 'The directory cannot contain a newline or comma.'
marker=$destination/.madlink-seed-container
if [[ -e $destination ]]; then
    [[ -d $destination ]] || fail 'The destination is not a directory.'
    if [[ -e $marker ]]; then
        [[ $(cat -- "$marker") == "$repo" ]] || fail 'The destination belongs to a different checkout.'
    elif [[ -n $(find "$destination" -mindepth 1 -maxdepth 1 -print -quit) ]]; then
        fail 'The destination is not empty and was not created by this script.'
    fi
fi
if ((remove)) && [[ -d $destination && ! -f $marker ]]; then
    fail 'The ownership marker is required before removing this directory.'
fi
for command in docker realpath flock; do
    command -v "$command" >/dev/null || fail "Required command not found: $command"
done
docker info >/dev/null
container="madlink-isolated-$(printf '%s' "$destination" | sha256sum | cut -c1-12)"

remove_container() {
    local container_id owner
    container_id=$(docker container ls --all --filter "name=^/${container}$" --format '{{.ID}}')
    if [[ -n $container_id ]]; then
        owner=$(docker inspect --format '{{index .Config.Labels "madlink.seed.directory"}}' "$container_id")
        [[ $owner == "$destination" ]] || fail "Refusing to remove an unrelated container: $container"
        docker rm --force --volumes "$container_id" >/dev/null
    fi
}

if ((remove)); then
    mkdir -p -- "$destination"
    exec 9>"$destination/.lock"
    flock -n 9 || fail 'Another seed-container run is using this directory.'
    if [[ -e $marker ]]; then
        [[ $(cat -- "$marker") == "$repo" ]] || fail 'The destination belongs to a different checkout.'
    elif [[ -n $(find "$destination" -mindepth 1 -maxdepth 1 ! -name .lock -print -quit) ]]; then
        fail 'The destination is not empty and was not created by this script.'
    else
        printf '%s\n' "$repo" > "$marker"
    fi
    remove_container
    # Detach the old directory before deleting it, so a new setup cannot be removed with it.
    removed=$(mktemp -d "${destination}.removing-XXXXXXXX")
    mv -T -- "$destination" "$removed"
    rm -rf -- "$removed"
    printf 'Removed isolated container and data: %s\nScreenshots kept: %s/tests/seed-container-screenshots\n' "$destination" "$repo"
    exit 0
fi

for command in dex python3 node; do
    command -v "$command" >/dev/null || fail "Required command not found: $command"
done
command -v "${CHROMIUM_BIN:-chromium}" >/dev/null || fail 'Chromium is missing; set CHROMIUM_BIN to its executable.'
node -e 'if (!globalThis.WebSocket) process.exit(1)' || fail 'Node.js 22+ with built-in WebSocket is required.'
[[ -r $repo/database/backup_database.sqlite ]] || fail 'database/backup_database.sqlite is missing or unreadable.'
for theme in aviditas humilis aura; do
    [[ -f $repo/themes/$theme/theme.toml ]] || fail "Local core theme missing: $theme"
done
mkdir -p -- "$destination"
exec 9>"$destination/.lock"
flock -n 9 || fail 'Another seed-container run is using this directory.'
printf '%s\n' "$repo" > "$marker"
work=$(mktemp -d "$destination/run-XXXXXXXX")
image="madlink-seed:${container#madlink-isolated-}"
printf '%s\n' "$container" > "$work/container-name"
trap 'printf "Setup failed. Preserved files: %s\n" "$work" >&2' ERR

printf 'Building current checkout (log: %s/build.log)\n' "$work"
if ! docker build --target runtime --build-arg FEATURE_SCRAPER=true --tag "$image" --file "$repo/docker/Dockerfile" "$repo" >"$work/build.log" 2>&1; then
    tail -60 "$work/build.log" >&2
    fail 'Docker build failed.'
fi
mkdir -p "$work/data/private" "$work/data/uploads" "$work/themes"
cp -aL "$repo/themes/." "$work/themes/"
if [[ -d $repo/storage/app/private ]]; then
    cp -aL "$repo/storage/app/private/." "$work/data/private/"
fi
if [[ -d $repo/storage/app/public/uploads ]]; then
    python3 - "$repo/storage/app/public/uploads" "$work/data/uploads" <<'PY'
import shutil
import sys

shutil.copytree(sys.argv[1], sys.argv[2], dirs_exist_ok=True, ignore_dangling_symlinks=True)
PY
elif [[ -d $repo/database/uploads ]]; then
    cp -aL "$repo/database/uploads/." "$work/data/uploads/"
fi
python3 - "$repo/database/backup_database.sqlite" "$work/data/database.sqlite" <<'PY'
import pathlib
import sqlite3
import sys

source = pathlib.Path(sys.argv[1]).resolve().as_uri() + '?mode=ro'
with sqlite3.connect(source, uri=True) as original, sqlite3.connect(sys.argv[2]) as copied:
    original.backup(copied)
PY
cp "$repo/tests/seed-container-fixtures.php" "$work/seed-container-fixtures.php"

remove_container
app_key=$(python3 -c 'import base64,secrets; print("base64:"+base64.b64encode(secrets.token_bytes(32)).decode())')
cat > "$work/container.env" <<ENV
APP_NAME=madlink
APP_ENV=local
APP_DEBUG=false
APP_KEY=$app_key
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
DB_CONNECTION=sqlite
DB_DATABASE=/data/database.sqlite
SESSION_DRIVER=file
SESSION_COOKIE=madlink_screenshot_session
SESSION_SECURE_COOKIE=false
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=array
LOG_CHANNEL=stderr
MADLINK_PRIVATE_STORAGE_PATH=/data/private
MADLINK_SCREENSHOT_SEED=1
FEATURE_SCRAPER=true
ENV
docker run -d --name "$container" \
    --label "madlink.seed.directory=$destination" \
    --publish 127.0.0.1::8080 \
    --env-file "$work/container.env" \
    --mount "type=bind,source=$work/data,target=/data" \
    --mount "type=bind,source=$work/themes,target=/app/themes" \
    --mount "type=bind,source=$work/seed-container-fixtures.php,target=/app/seed-container-fixtures.php,readonly" \
    --entrypoint sleep "$image" infinity >/dev/null
port=$(docker inspect --format '{{(index (index .NetworkSettings.Ports "8080/tcp") 0).HostPort}}' "$container")
base_url="http://127.0.0.1:$port"
printf '%s\n' "$base_url" > "$work/url"
cd "$work"
dex --assign "$container" >/dev/null
export DEX_USER="$(id -u):$(id -g)"
DEX_USER=0:0 dex sh -c 'mkdir -p /app/storage/framework/cache/data /app/storage/framework/sessions /app/storage/framework/views /app/storage/logs; chown -R "$1" /app/storage /app/bootstrap/cache /config; ln -sfn /data/uploads /app/storage/app/public/uploads; ln -sfn /app/storage/app/public /app/public/storage' sh "$DEX_USER"
printf 'APP_URL=%s\nSANCTUM_STATEFUL_DOMAINS=127.0.0.1:%s\nPASSKEYS_ALLOWED_ORIGINS=%s\n' "$base_url" "$port" "$base_url" > "$work/app.env"
docker cp "$work/app.env" "$container:/app/.env" >/dev/null
DEX_USER=0:0 dex chown "$DEX_USER" /app/.env
dex php artisan config:clear --no-interaction
dex php artisan migrate --force --no-interaction
dex php artisan themes:scan --strict --no-interaction
dex php /app/seed-container-fixtures.php
# dex allocates a TTY for terminal output; closing it can kill the
# background shell before nohup starts. Keep this launch non-interactive.
dex sh -c 'nohup php artisan octane:frankenphp --host=0.0.0.0 --port=8080 --workers=2 --caddyfile=/app/docker/octane.Caddyfile </dev/null >/data/server.log 2>&1 &' </dev/null >"$work/launch.log" 2>&1
python3 - "$base_url" <<'PY'
import sys
import time
import urllib.request

for attempt in range(60):
    try:
        with urllib.request.urlopen(sys.argv[1] + '/dashboard/login', timeout=2) as response:
            if response.status == 200:
                break
    except (OSError, TimeoutError):
        time.sleep(1)
else:
    raise SystemExit('Container did not become ready; inspect data/server.log.')
PY
mkdir -p "$repo/tests/seed-container-screenshots"
screenshots=$(mktemp -d "$repo/tests/seed-container-screenshots/run-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXX")
printf 'Container ready: %s\nCapturing screenshots: %s\n' "$base_url" "$screenshots"
capture_failed=0
for color_scheme in light dark; do
    node "$repo/tests/seed-container-screenshots.mjs" "$work/data/screenshot-login.json" "$screenshots/$color_scheme-mode" "$color_scheme" || capture_failed=1
done
((capture_failed == 0)) || fail 'One or more screenshot captures failed; inspect the manifests.'
printf '\nScreenshots: %s\nContainer: %s\nURL: %s\nState and private login: %s\nStop: docker stop %s\n' "$screenshots" "$container" "$base_url" "$work" "$container"

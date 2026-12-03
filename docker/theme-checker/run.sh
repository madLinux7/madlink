#!/bin/sh
set -eu
if [ "$#" -ne 8 ]; then
    echo 'Usage: run.sh IMAGE ARCHIVE SLUG THEME_VERSION REPOSITORY SHA256 OUTPUT_DIRECTORY COMMIT' >&2
    exit 2
fi
image=$1
archive=$(realpath "$2")
output=$(realpath "$7")
case "$image" in ghcr.io/madlinux7/madlink-theme-checker@sha256:*|madlink-theme-checker:local-*) ;; *) echo 'Use the published image digest or a locally built commit tag.' >&2; exit 2;; esac
exec docker run --init --rm --network none --read-only --cap-drop ALL --security-opt no-new-privileges \
    --user "$(id -u):$(id -g)" --pids-limit 128 --memory 768m --cpus 1 \
    --tmpfs /tmp:rw,nosuid,nodev,size=256m \
    --tmpfs /app/storage:rw,nosuid,nodev,size=64m,mode=1777 \
    --tmpfs /app/bootstrap/cache:rw,nosuid,nodev,size=16m,mode=1777 \
    --mount "type=bind,src=$archive,dst=/candidate.tar.gz,readonly" \
    --mount "type=bind,src=$output,dst=/report" \
    "$image" /candidate.tar.gz "$3" --theme-version="$4" --repository="$5" --sha256="$6" --output=/report --commit="$8"

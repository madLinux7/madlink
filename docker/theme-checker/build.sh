#!/bin/sh
set -eu
[ "$#" -eq 1 ] || { echo 'Usage: build.sh CORE_COMMIT' >&2; exit 2; }
revision=$(git rev-parse --verify "$1^{commit}")
context=$(mktemp -d /tmp/madlink-checker-build.XXXXXX)
trap 'rm -rf "$context"' EXIT HUP INT TERM
git archive "$revision" | tar -x -C "$context"
. "$context/docker/theme-checker/build-inputs.env"
docker build --target theme-checker \
    --build-arg "CORE_COMMIT=$revision" \
    --build-arg "FRANKENPHP_IMAGE=$FRANKENPHP_IMAGE" \
    --build-arg "NODE_IMAGE=$NODE_IMAGE" \
    --build-arg "COMPOSER_IMAGE=$COMPOSER_IMAGE" \
    --build-arg "RUST_IMAGE=$RUST_IMAGE" \
    -t "ghcr.io/madlinux7/madlink-theme-checker:$revision" \
    -t "madlink-theme-checker:local-$revision" \
    -f "$context/docker/Dockerfile" "$context"

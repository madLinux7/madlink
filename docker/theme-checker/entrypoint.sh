#!/bin/sh
set -eu
mkdir -p /app/storage/framework/views /app/storage/framework/cache/data /app/storage/logs
exec timeout 120 php -d memory_limit=256M -d max_execution_time=90 /app/artisan themes:check-package "$@" --no-interaction

#!/bin/sh
# Entrypoint for the app image (php-fpm, scheduler and horizon containers all use it).
# Caches config, routes, events and views from the runtime environment, then runs the container's command.
set -eu

if [ "${SKIP_OPTIMIZE:-0}" != "1" ]; then
    php artisan optimize --no-interaction
fi

exec "$@"

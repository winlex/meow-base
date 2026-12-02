#!/bin/sh
set -eu

if [ "${1:-}" != "php-fpm" ]; then
    exec "$@"
fi

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "[entrypoint] ensuring database schema"
    php /var/www/html/bin/migrate.php
fi

echo "[entrypoint] starting php-fpm"
php-fpm -F &
fpm_pid=$!
stopping=0

shutdown() {
    if [ "$stopping" -eq 1 ]; then
        return
    fi
    stopping=1
    echo "[entrypoint] graceful shutdown requested, draining php-fpm workers"
    kill -QUIT "$fpm_pid" 2>/dev/null || true
    wait "$fpm_pid" 2>/dev/null || true
    echo "[entrypoint] php-fpm stopped"
    exit 0
}

trap shutdown TERM INT QUIT

set +e
wait "$fpm_pid"
status=$?
set -e

# A signal interrupts wait(); give the trap a chance to run before exiting.
if [ "$stopping" -eq 0 ]; then
    wait "$fpm_pid" 2>/dev/null || true
fi

exit "$status"

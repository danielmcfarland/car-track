#!/bin/sh
set -e

# Keep a generated key in the data volume so sessions survive upgrades.
if [ -z "$APP_KEY" ]; then
    if [ ! -s /data/app.key ]; then
        (umask 077 && php artisan key:generate --show --no-ansi > /data/app.key)
    fi
    APP_KEY="$(cat /data/app.key)"
    export APP_KEY
fi

[ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

exec "$@"

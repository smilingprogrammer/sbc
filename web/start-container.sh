#!/bin/bash
set -euo pipefail

if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    : "${DB_DATABASE:?Set DB_DATABASE to the persistent SQLite file path}"
    mkdir -p "$(dirname "$DB_DATABASE")"
    touch "$DB_DATABASE"
fi

mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views
php artisan config:clear
php artisan migrate --force --no-interaction
php artisan optimize

exec docker-php-entrypoint --config /Caddyfile --adapter caddyfile

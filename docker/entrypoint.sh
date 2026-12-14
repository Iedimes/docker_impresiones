#!/bin/sh
set -e

cd /var/www/html

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/framework/testing storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

touch .env
chown www-data:www-data .env
grep -q '^APP_KEY=' .env || echo 'APP_KEY=' >> .env

if [ -z "${APP_KEY:-}" ] && [ -f artisan ]; then
    php artisan key:generate --force --no-interaction
    APP_KEY="$(sed -n 's/^APP_KEY=//p' .env)"
    export APP_KEY
fi

php artisan config:clear --no-interaction >/dev/null 2>&1 || true
php artisan cache:clear --no-interaction >/dev/null 2>&1 || true
php artisan view:cache --no-interaction >/dev/null 2>&1 || true
php artisan storage:link --force --no-interaction

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

exec "$@"


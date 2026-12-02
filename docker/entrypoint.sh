#!/bin/sh
set -e

cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY belum diisi di Environment Dokploy." >&2
    exit 1
fi

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

if [ "${CONTAINER_ROLE:-app}" = "app" ]; then
    php artisan migrate --force
    [ -L public/storage ] || php artisan storage:link
fi

php artisan optimize

mkdir -p /tmp/nginx/client_body /tmp/nginx/fastcgi
chown -R www-data:www-data storage bootstrap/cache /tmp/nginx

exec "$@"

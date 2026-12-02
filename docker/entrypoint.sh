#!/bin/sh

set -eu

cd /var/www/html

if [ ! -f .env ]; then
    cp .env.example .env
fi

if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64:' .env; then
    echo "[entrypoint] APP_KEY is not set; generating a key for this container."
    echo "[entrypoint] Set APP_KEY in Render so it stays stable across restarts and deploys."
    php artisan key:generate --force --no-interaction
fi

export PORT="${PORT:-10000}"

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

su-exec www-data php artisan storage:link --force >/dev/null 2>&1 || true

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "[entrypoint] Running database migrations..."
    su-exec www-data php artisan migrate --force --no-interaction
fi

su-exec www-data php artisan config:cache
su-exec www-data php artisan view:cache

envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/http.d/default.conf

exec supervisord -c /etc/supervisord.conf

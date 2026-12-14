#!/bin/sh
# Prepares the control server, then runs the command (the web server by default).
# Only the web container migrates the database and creates the first administrator;
# other commands of the same image (the scheduler) wait for it.
set -eu
cd /app
mkdir -p /tmp/laravel/views /tmp/caddy

web=false
[ "${1:-}" = frankenphp ] && web=true

if [ -z "${APP_KEY:-}" ]; then
  if [ ! -s /data/app.key ] && [ "$web" = false ]; then
    for _ in $(seq 60); do [ -s /data/app.key ] && break; sleep 1; done
  fi
  if [ ! -s /data/app.key ]; then
    umask 077
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > /data/app.key
    echo "cdn-control: new app key in /data/app.key (keep it: it decrypts the stored private keys and 2FA secrets)"
  fi
  APP_KEY="$(cat /data/app.key)"
  export APP_KEY
fi

if [ "$web" = true ]; then
  if [ "${DB_CONNECTION:-sqlite}" = sqlite ]; then
    [ -f "${DB_DATABASE:-/data/database.sqlite}" ] || (umask 077; : > "${DB_DATABASE:-/data/database.sqlite}")
  fi
  php artisan migrate --force --no-interaction
  if [ -n "${CDN_ADMIN_EMAIL:-}" ]; then
    php artisan cdn:user "$CDN_ADMIN_EMAIL" --name="${CDN_ADMIN_NAME:-Administrator}" --if-no-users --no-interaction
  fi
fi
php artisan view:cache --no-interaction >/dev/null
php artisan route:cache --no-interaction >/dev/null

exec "$@"

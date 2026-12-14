# syntax=docker/dockerfile:1
# cdn-control: the Laravel control panel on FrankenPHP, one container, runs as a normal user.
# State lives in the database: SQLite in /data by default, PostgreSQL when DB_CONNECTION=pgsql.

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts

FROM dunglas/frankenphp:1-php8.4-alpine

ARG APP_VERSION=dev
ARG UID=1000
LABEL org.opencontainers.image.title="cdn-control" \
      org.opencontainers.image.description="Control panel of the self-hosted CDN: websites, DNS, global load balancing, edge nodes" \
      org.opencontainers.image.source="https://github.com/jwklijnsma/cdn" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.version="${APP_VERSION}"

RUN install-php-extensions intl opcache pdo_sqlite pdo_pgsql \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php=Off\n' > "$PHP_INI_DIR/conf.d/zz-cdn.ini" \
 && adduser -D -u "${UID}" app \
 && setcap -r /usr/local/bin/frankenphp \
 && mkdir -p /data \
 && chown -R app:app /data

WORKDIR /app
COPY --from=vendor --chown=root:root /app /app
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/cdn-control-entrypoint

# Everything the application writes goes to /data (database, app key) or /tmp (caches),
# so the image itself can be mounted read-only.
ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_VERSION=${APP_VERSION} \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/data/database.sqlite \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    LOG_CHANNEL=stderr \
    SERVER_NAME=:8080 \
    XDG_DATA_HOME=/tmp/caddy \
    XDG_CONFIG_HOME=/tmp/caddy \
    VIEW_COMPILED_PATH=/tmp/laravel/views \
    APP_SERVICES_CACHE=/tmp/laravel/services.php \
    APP_PACKAGES_CACHE=/tmp/laravel/packages.php \
    APP_CONFIG_CACHE=/tmp/laravel/config.php \
    APP_ROUTES_CACHE=/tmp/laravel/routes.php \
    APP_EVENTS_CACHE=/tmp/laravel/events.php

USER app
VOLUME ["/data"]
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s CMD wget -qO- http://127.0.0.1:8080/up >/dev/null || exit 1

ENTRYPOINT ["cdn-control-entrypoint"]
CMD ["frankenphp", "php-server", "--listen", ":8080", "--root", "/app/public"]

# syntax=docker/dockerfile:1

ARG FRANKENPHP_IMAGE=dunglas/frankenphp:php8.6-alpine
ARG NODE_IMAGE=node:24-alpine
ARG COMPOSER_IMAGE=composer:2
ARG RUST_IMAGE=rust:1-alpine

FROM ${COMPOSER_IMAGE} AS composer-binary

FROM ${NODE_IMAGE} AS frontend-builder

ARG PNPM_VERSION=12.9.0

ENV CI=true \
    PNPM_HOME=/pnpm \
    PATH=/pnpm:${PATH}

RUN corepack enable \
    && corepack prepare "pnpm@${PNPM_VERSION}" --activate

WORKDIR /app

# Install frontend dependencies before copying source so normal application
# changes do not invalidate either dependency layer.
COPY package.json pnpm-lock.yaml ./
RUN pnpm config set store-dir /pnpm/store \
    && pnpm install --frozen-lockfile --ignore-scripts

WORKDIR /app/dashboard
COPY dashboard/package.json dashboard/pnpm-lock.yaml dashboard/pnpm-workspace.yaml ./
RUN pnpm config set store-dir /pnpm/store \
    && pnpm install --frozen-lockfile --ignore-scripts

WORKDIR /app
COPY vite.config.js ./
COPY resources/js ./resources/js
RUN mkdir -p public \
    && pnpm run build

COPY dashboard/index.html dashboard/tsconfig.json dashboard/tsconfig.node.json dashboard/vite.config.ts ./dashboard/
COPY dashboard/public ./dashboard/public
COPY dashboard/src ./dashboard/src
COPY resources/views/legal/legal-content.css ./resources/views/legal/legal-content.css
COPY public/assets ./public/assets
RUN cd dashboard \
    && pnpm run build

# svg-hush publishes no binaries. Alpine's Rust target is musl, so the result is one static file.
FROM ${RUST_IMAGE} AS svg-hush-builder

ARG SVG_HUSH_VERSION=0.9.7

RUN cargo install svg-hush --version "=${SVG_HUSH_VERSION}" --locked --root /out

FROM scratch AS application-source

COPY artisan composer.json LICENSE AUTHORS /app/
COPY app /app/app
COPY bootstrap /app/bootstrap
COPY config /app/config
COPY database /app/database
COPY lang /app/lang
COPY public /app/public
COPY resources /app/resources
COPY routes /app/routes
COPY themes/.themes-are-stored-here /app/themes/.themes-are-stored-here

FROM ${FRANKENPHP_IMAGE} AS php-base

RUN install-php-extensions \
    pdo_sqlite \
    pdo_pgsql \
    gd \
    intl \
    mbstring \
    opcache \
    pcntl \
    sockets

RUN apk add --no-cache ffmpeg vips-tools

# Sanitizes uploaded SVG files. Root-owned in an image layer, so the application cannot replace it.
COPY --from=svg-hush-builder /out/bin/svg-hush /usr/local/bin/svg-hush

FROM php-base AS vendor-builder

COPY --from=composer-binary /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

# Resolve locked production packages in a cacheable layer. Laravel scripts run
# after the application bootstrap has been copied below.
COPY composer.json composer.lock ./
RUN COMPOSER_CACHE_DIR=/tmp/composer-cache composer install \
        --no-dev \
        --no-autoloader \
        --no-interaction \
        --no-progress \
        --no-scripts \
        --prefer-dist \
    && rm -rf /tmp/composer-cache

COPY --from=application-source /app /app

RUN mkdir -p bootstrap/cache public /data/geoip \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/frankenphp-worker.php

# Keep the existing build-argument interface inside this discarded stage. Pass
# the credential through the process environment and suppress downloader output
# so a transport error cannot print its credential-bearing URL into build logs.
ARG MAXMIND_LICENSE_KEY=""
RUN if [ -n "${MAXMIND_LICENSE_KEY}" ]; then \
        MAXMIND_LICENSE_KEY="${MAXMIND_LICENSE_KEY}" \
            php artisan app:download-geoip --provider=maxmind > /dev/null 2>&1 || true; \
    fi

FROM php-base AS runtime

ARG FEATURE_SCRAPER=false
# The image variant decides link import; a FEATURE_SCRAPER line in .env still overrides it.
ENV FEATURE_SCRAPER=${FEATURE_SCRAPER}
RUN apk add --no-cache sqlite su-exec \
    && if [ "${FEATURE_SCRAPER}" = "true" ]; then \
        apk add --no-cache chromium nss freetype harfbuzz ttf-freefont; \
    fi

# Responses must not name the PHP version (no X-Powered-By header); logged stack traces carry no call arguments.
RUN printf 'expose_php = Off\nzend.exception_ignore_args = On\n' > /usr/local/etc/php/conf.d/zz-madlink-security.ini

WORKDIR /app

RUN mkdir -p \
        /app/bootstrap/cache \
        /app/storage/app/private \
        /app/storage/app/public \
        /app/storage/framework/cache/data \
        /app/storage/framework/sessions \
        /app/storage/framework/testing \
        /app/storage/framework/views \
        /app/storage/logs \
        /config \
        /data/geoip \
        /data/uploads \
    && chown -R www-data:www-data /app/bootstrap/cache /app/storage /config /data

COPY --from=application-source --chown=www-data:www-data /app /app

COPY --from=vendor-builder --chown=www-data:www-data /app/vendor ./vendor
COPY --from=vendor-builder --chown=www-data:www-data /app/bootstrap/cache ./bootstrap/cache
COPY --from=vendor-builder --chown=www-data:www-data /app/public/frankenphp-worker.php ./public/frankenphp-worker.php
COPY --from=vendor-builder --chown=www-data:www-data /data/geoip /data/geoip
COPY --from=frontend-builder --chown=www-data:www-data /app/public/build ./public/build
COPY --from=frontend-builder --chown=www-data:www-data /app/dashboard/dist ./dashboard/dist
COPY docker/entrypoint.sh ./docker/entrypoint.sh
COPY docker/initialize-app-key.php ./docker/initialize-app-key.php
COPY docker/octane.Caddyfile ./docker/octane.Caddyfile
COPY docker/php-upload-limits.ini ./docker/php-upload-limits.ini

VOLUME ["/data", "/app/themes"]

EXPOSE 8080

ENTRYPOINT ["/app/docker/entrypoint.sh"]

# Built only from a recorded trusted core revision. Candidate packages are data.
FROM runtime AS theme-checker
ARG CORE_COMMIT
LABEL org.opencontainers.image.source="https://github.com/madLinux7/madlink" \
      org.opencontainers.image.revision="${CORE_COMMIT}"
RUN test -n "$CORE_COMMIT" \
    && apk add --no-cache nodejs python3 git chromium nss freetype harfbuzz ttf-freefont
COPY --from=frontend-builder /app/dashboard/node_modules /app/dashboard/node_modules
COPY docker/theme-checker /app/docker/theme-checker
ENV APP_ENV=testing APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE=:memory: \
    CACHE_STORE=array SESSION_DRIVER=array LOG_CHANNEL=stderr MADLINK_THEME_CHECKER=true
ENTRYPOINT ["/app/docker/theme-checker/entrypoint.sh"]

# Development image: PHP tooling runs here through dex, never on the host.
# Pint's --dirty mode shells out to git.
FROM runtime AS dev
COPY --from=composer-binary /usr/bin/composer /usr/local/bin/composer
RUN apk add --no-cache git
# dex runs as the host uid, which has no home directory in the container.
# Chromium does not start without a writable config directory.
ENV COMPOSER_HOME=/tmp/composer \
    XDG_CONFIG_HOME=/tmp/xdg-config

FROM runtime AS production

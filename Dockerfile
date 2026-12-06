# syntax=docker/dockerfile:1.7
#
# Production images (SPEC §23). Two targets from one build:
#   app  php-fpm with the application code   (ghcr.io/<owner>/chama-platform-laravel/app)
#   web  nginx serving public/ and proxying PHP to app:9000   (…/web)
# Both are multi-arch (linux/amd64, linux/arm64): the build stage runs natively on the build machine, and the runtime
# stages only `apk add` prebuilt Alpine packages, so the emulated arm64 half stays fast.

ARG ALPINE_VERSION=3.24
ARG NGINX_VERSION=1.30

# ---------------------------------------------------------------------------------------------------------------------
# build: Composer dependencies, front-end assets (Wayfinder needs PHP, Vite needs Node)
# ---------------------------------------------------------------------------------------------------------------------
FROM --platform=$BUILDPLATFORM alpine:${ALPINE_VERSION} AS build

RUN apk add --no-cache \
        php84 php84-ctype php84-curl php84-dom php84-fileinfo php84-iconv php84-intl php84-mbstring php84-openssl \
        php84-phar php84-session php84-simplexml php84-tokenizer php84-xml php84-xmlreader php84-xmlwriter php84-zip \
        php84-bcmath php84-pdo php84-sodium php84-pcntl php84-posix \
        nodejs npm unzip \
    && ln -s /usr/bin/php84 /usr/bin/php

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Dependencies first, so code changes don't invalidate these layers.
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/root/.composer/cache \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY package.json package-lock.json ./
# Docker's default network is IPv4-only; prefer IPv4 so Node doesn't stall trying IPv6 first on slow links.
ENV NODE_OPTIONS="--dns-result-order=ipv4first --network-family-autoselection-attempt-timeout=5000"
RUN --mount=type=cache,target=/root/.npm \
    npm ci --no-audit --no-fund --fetch-retries=5 --fetch-retry-mintimeout=20000 --fetch-timeout=300000

COPY . .

# The optimised, authoritative classmap is what production loads. package:discover runs from post-autoload-dump.
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && npm run build \
    && rm -rf node_modules

# ---------------------------------------------------------------------------------------------------------------------
# app: php-fpm
# ---------------------------------------------------------------------------------------------------------------------
FROM alpine:${ALPINE_VERSION} AS app

RUN apk add --no-cache \
        php84 php84-fpm php84-opcache \
        php84-bcmath php84-ctype php84-curl php84-dom php84-fileinfo php84-gd php84-iconv php84-intl php84-mbstring \
        php84-openssl php84-pcntl php84-pdo php84-pdo_mysql php84-pdo_pgsql php84-pecl-redis php84-posix \
        php84-session php84-simplexml php84-sodium php84-tokenizer php84-xml php84-xmlreader php84-xmlwriter php84-zip \
        tini \
    && ln -s /usr/bin/php84 /usr/bin/php \
    && (getent group www-data || addgroup -g 82 -S www-data) \
    && (getent passwd www-data || adduser -u 82 -D -S -G www-data -h /var/www www-data)

COPY deploy/php/php.ini /etc/php84/conf.d/99-production.ini
COPY deploy/php/www.conf /etc/php84/php-fpm.d/www.conf
COPY deploy/scripts/entrypoint.sh /usr/local/bin/entrypoint

WORKDIR /var/www/html

COPY --from=build --chown=www-data:www-data /app /var/www/html

USER www-data

EXPOSE 9000

ENTRYPOINT ["/sbin/tini", "--", "/usr/local/bin/entrypoint"]
CMD ["php-fpm84", "--nodaemonize"]

# ---------------------------------------------------------------------------------------------------------------------
# web: nginx in front of app
# ---------------------------------------------------------------------------------------------------------------------
FROM nginx:${NGINX_VERSION}-alpine AS web

COPY deploy/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/public /var/www/html/public

HEALTHCHECK --interval=15s --timeout=3s --start-period=20s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1/up || exit 1

# Production image: nginx + php-fpm + Reverb + queue worker in one container.
# Build from the repo root:
#   docker build -f docker/production/Dockerfile -t minesweepmmo .

# ─── Composer dependencies ───────────────────────────────────────────────────
FROM composer:2 AS vendor

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --ignore-platform-reqs

# ─── Frontend assets ─────────────────────────────────────────────────────────
FROM node:24-alpine AS assets

# Public Pusher-protocol key baked into the JS bundle. It is not a secret.
# Host/port/scheme are left empty so the browser connects to the page's own host.
ARG VITE_REVERB_APP_KEY=minesweepmmo-key
ARG VITE_APP_NAME="Minesweep Online"
ENV VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    VITE_APP_NAME=${VITE_APP_NAME}

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# ─── Runtime ─────────────────────────────────────────────────────────────────
FROM php:8.5-fpm-alpine

ARG VITE_REVERB_APP_KEY=minesweepmmo-key

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN apk add --no-cache nginx supervisor \
    && install-php-extensions pdo_pgsql gd intl zip bcmath pcntl opcache \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY docker/production/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/production/nginx.conf /etc/nginx/nginx.conf
COPY docker/production/supervisord.conf /etc/supervisord.conf
COPY docker/production/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

WORKDIR /var/www/html

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && rm /usr/bin/composer \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Sensible defaults for a self-hosted container. Override any of these at runtime.
ENV APP_NAME="Minesweep Online" \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    DB_CONNECTION=pgsql \
    DB_HOST=db \
    DB_PORT=5432 \
    DB_DATABASE=minesweepmmo \
    DB_USERNAME=minesweepmmo \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    BROADCAST_CONNECTION=reverb \
    MAIL_MAILER=log \
    REVERB_APP_ID=minesweepmmo \
    REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    REVERB_HOST=127.0.0.1 \
    REVERB_PORT=8080 \
    REVERB_SCHEME=http

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD wget -qO- http://127.0.0.1/up > /dev/null || exit 1

ENTRYPOINT ["entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]

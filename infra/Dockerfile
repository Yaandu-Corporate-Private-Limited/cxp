FROM node:24-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources resources
COPY vite.config.ts tsconfig.json ./
RUN npm run build

FROM composer:2 AS composer

FROM php:8.4-fpm-bookworm AS application
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql pcntl bcmath \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --no-autoloader
COPY artisan ./
COPY app app
COPY bootstrap bootstrap
COPY config config
COPY database database
COPY public public
RUN test ! -e public/hot && test ! -L public/hot
COPY resources resources
COPY routes routes
COPY storage storage
COPY --from=frontend /app/public/build public/build
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && mkdir -p storage/app/private/evidence \
    && chown -R www-data:www-data storage bootstrap/cache

FROM nginx:stable-alpine AS edge
COPY infra/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=application /app/public /app/public

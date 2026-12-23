FROM node:24-alpine AS frontend
WORKDIR /app
COPY package*.json .npmrc ./
RUN npm ci --ignore-scripts
COPY resources ./resources
COPY vite.config.ts tsconfig.json ./
RUN npm run build

FROM composer:2 AS composer

FROM php:8.5-fpm-alpine AS runtime
WORKDIR /app
RUN apk add --no-cache libpq icu-libs libzip supervisor \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers libpq-dev icu-dev libzip-dev \
    && docker-php-ext-install pdo_pgsql pcntl intl zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps
COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
COPY --from=frontend /app/public/build ./public/build
COPY ops/worker.conf /etc/agentcore-worker.conf
COPY ops/privacy.ini /usr/local/etc/php/conf.d/agentcore-privacy.ini
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data

FROM nginx:1.28-alpine AS web
COPY ops/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /app/public
COPY --from=frontend /app/public/build /app/public/build

FROM runtime AS testing
USER root
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --prefer-dist --no-scripts \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data

FROM runtime AS app

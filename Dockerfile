FROM node:18-bullseye-slim AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY webpack.mix.js ./
COPY public ./public
RUN NODE_ENV=production NODE_OPTIONS=--openssl-legacy-provider node node_modules/webpack/bin/webpack.js --no-progress --hide-modules --config=node_modules/laravel-mix/setup/webpack.config.js

FROM composer:2 AS composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist \
    --ignore-platform-req=php --ignore-platform-req=ext-ldap --ignore-platform-req=ext-gd
COPY . .
RUN composer dump-autoload --optimize --no-dev \
    --ignore-platform-req=php --ignore-platform-req=ext-ldap

FROM php:8.2-fpm-bookworm

ARG DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates curl gnupg2 apt-transport-https \
    libfreetype6-dev libjpeg62-turbo-dev libpng-dev libzip-dev libicu-dev \
    libldap2-dev libpq-dev libxml2-dev unzip git \
    unixodbc unixodbc-dev libreoffice-writer fonts-liberation && \
    curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg && \
    echo "deb [arch=amd64,arm64 signed-by=/usr/share/keyrings/microsoft-prod.gpg] https://packages.microsoft.com/debian/12/prod bookworm main" \
      > /etc/apt/sources.list.d/microsoft-prod.list && \
    apt-get update && ACCEPT_EULA=Y apt-get install -y --no-install-recommends msodbcsql18 && \
    rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg && \
    docker-php-ext-configure ldap --with-libdir=lib/x86_64-linux-gnu && \
    docker-php-ext-install -j"$(nproc)" bcmath gd intl ldap pdo_pgsql pgsql zip

RUN pecl install sqlsrv-5.12.0 pdo_sqlsrv-5.12.0 && \
    docker-php-ext-enable sqlsrv pdo_sqlsrv

COPY --from=composer /app /var/www/html
COPY --from=assets /app/public /var/www/html/public

COPY docker/php/php.ini /usr/local/etc/php/conf.d/laravel.ini
COPY docker/php/php-fpm.conf /usr/local/etc/php-fpm.d/zz-laravel.conf
COPY docker/entrypoint.sh /usr/local/bin/laravel-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/laravel-entrypoint && \
    chmod +x /usr/local/bin/laravel-entrypoint && \
    mkdir -p storage/framework/{cache,data,sessions,testing,views} storage/logs bootstrap/cache && \
    chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

WORKDIR /var/www/html
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

ENTRYPOINT ["laravel-entrypoint"]
CMD ["php-fpm"]


FROM php:8.3-fpm-bookworm AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev unzip \
    && docker-php-ext-install mbstring pdo_mysql \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY backend/ ./
RUN mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage

FROM base AS seed
RUN composer install --no-interaction --prefer-dist --optimize-autoloader
COPY deploy/Phase7DemoSeeder.php database/seeders/

FROM base AS runtime
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

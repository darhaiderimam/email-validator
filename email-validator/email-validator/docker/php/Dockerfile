FROM php:8.3-fpm-alpine

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install dependencies first so Docker can cache this layer
COPY composer.json ./
RUN composer install --no-interaction --prefer-dist --no-progress

COPY . .

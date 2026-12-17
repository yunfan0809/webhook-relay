FROM composer:2 AS composer
WORKDIR /app
COPY composer.* ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader
FROM php:8.3-cli
COPY --from=composer /usr/bin/composer /usr/bin/composer
RUN docker-php-ext-install pdo_mysql pcntl
WORKDIR /app
COPY --from=composer /app/vendor vendor
COPY . .
RUN composer dump-autoload --no-scripts && php artisan package:discover
RUN touch .env

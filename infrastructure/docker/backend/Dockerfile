FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
    bash \
    curl \
    icu-dev \
    libpq-dev \
    libzip-dev \
    oniguruma-dev \
    linux-headers \
    $PHPIZE_DEPS \
    && docker-php-ext-install pdo pdo_pgsql pgsql bcmath intl pcntl sockets zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2.9 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY apps/backend /var/www/html

RUN composer install --no-interaction --prefer-dist --optimize-autoloader || true

EXPOSE 9000
CMD ["php-fpm"]

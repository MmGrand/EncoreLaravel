FROM php:8.5-cli-alpine AS dependencies

RUN apk add --no-cache git libpq-dev postgresql-dev unzip \
    && docker-php-ext-install pdo_pgsql

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

FROM php:8.5-fpm-alpine

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev \
    && docker-php-ext-install pdo_pgsql \
    && apk add --no-cache libpq \
    && apk del .build-deps

WORKDIR /var/www/html

COPY --from=dependencies /var/www/html /var/www/html

RUN chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]

FROM php:8.5-cli-alpine

RUN apk add --no-cache git libpq-dev postgresql-dev sqlite-dev unzip \
    && docker-php-ext-install pdo_pgsql pdo_sqlite

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .

RUN composer install --no-interaction --prefer-dist

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

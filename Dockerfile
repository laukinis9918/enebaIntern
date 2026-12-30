FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev libpq-dev libxml2-dev libzip-dev unzip \
    && docker-php-ext-install curl mbstring opcache pdo_pgsql pgsql xml zip \
    && a2enmod headers rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY backend/ ./
COPY deployment/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY deployment/render-entrypoint.sh /usr/local/bin/render-entrypoint

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/render-entrypoint

ENV PORT=10000
EXPOSE 10000

CMD ["sh", "/usr/local/bin/render-entrypoint"]

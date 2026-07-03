# ── SasaSend API (Laravel) — production image for Railway ──────────────────
# nginx + php-fpm in one container. Listens on $PORT (Railway injects it).
FROM php:8.3-fpm-alpine

# PHP extensions via the reliable installer (handles redis/gd/intl build deps).
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    pdo_mysql mbstring intl zip gd bcmath pcntl opcache redis

# Web server + envsubst (for templating $PORT into nginx) + composer.
RUN apk add --no-cache nginx gettext
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install PHP deps first for layer caching.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# App code.
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/nginx.conf.template /etc/nginx/nginx.conf.template
COPY docker/start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

ENV PORT=8080
EXPOSE 8080

CMD ["/usr/local/bin/start.sh"]

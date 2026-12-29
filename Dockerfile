FROM node:22-slim AS assets
WORKDIR /app
COPY package.json ./
RUN npm install --no-audit --no-fund
COPY resources ./resources
COPY public/js ./public/js
RUN mkdir -p public && npm run build

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_mysql intl opcache zip gd exif
RUN printf 'upload_max_filesize=6M\npost_max_size=8M\nmax_file_uploads=10\nmemory_limit=256M\n' > /usr/local/etc/php/conf.d/erp.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN mkdir -p bootstrap/cache storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress
COPY --from=assets /app/public/css ./public/css
COPY --from=assets /app/public/fonts ./public/fonts
CMD ["sh", "docker/start.sh"]

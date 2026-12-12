# Stage 1: Build frontend assets
FROM node:22-alpine AS frontend
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

# Stage 2: PHP + Nginx
FROM serversideup/php:8.3-fpm-nginx
WORKDIR /var/www/html

ENV PHP_OPCACHE_ENABLE=1 \
    SSL_MODE=off \
    HEALTHCHECK_PATH=/up \
    AUTORUN_ENABLED=true

# 1. Install Composer dependencies first (cached unless lockfile changes)
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-autoloader --no-scripts

# 2. Copy the rest of the Laravel app and build optimized autoloader
COPY --chown=www-data:www-data . /var/www/html
RUN composer dump-autoload --no-dev --optimize

# 3. Copy built Vite assets from Stage 1 (after COPY . .)
COPY --from=frontend --chown=www-data:www-data /app/public/build /var/www/html/public/build
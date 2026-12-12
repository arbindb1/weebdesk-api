# Stage 1: Build backend dependencies + Vite assets (with PHP available for Wayfinder)
FROM serversideup/php:8.3-fpm-nginx AS builder
USER root
WORKDIR /var/www/html

# Install Node.js 22 for Vite
RUN apt-get update && apt-get install -y curl \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y nodejs \
    && rm -rf /var/lib/apt/lists/*

# Install Composer dependencies
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-autoloader --no-scripts

# Install Node dependencies
COPY package*.json ./
RUN npm ci

# Copy app code, finalize autoloader, and build Vite assets
COPY . .
RUN composer dump-autoload --no-dev --optimize
RUN npm run build

# Stage 2: Clean production PHP + Nginx image (no Node.js)
FROM serversideup/php:8.3-fpm-nginx
WORKDIR /var/www/html

ENV PHP_OPCACHE_ENABLE=1 \
    SSL_MODE=off \
    HEALTHCHECK_PATH=/up \
    AUTORUN_ENABLED=true

COPY --chown=www-data:www-data . /var/www/html
COPY --from=builder --chown=www-data:www-data /var/www/html/vendor /var/www/html/vendor
COPY --from=builder --chown=www-data:www-data /var/www/html/public/build /var/www/html/public/build
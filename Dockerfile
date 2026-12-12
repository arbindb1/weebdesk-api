# Stage 1: Build frontend assets
FROM node:22-alpine AS frontend
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

# Stage 2: PHP + Nginx (your existing stage)
FROM serversideup/php:8.3-fpm-nginx
WORKDIR /var/www/html

# ... your existing composer install and COPY . . lines ...

# Copy built Vite assets from Stage 1 (place this AFTER `COPY . .`)
COPY --from=frontend --chown=www-data:www-data /app/public/build /var/www/html/public/build
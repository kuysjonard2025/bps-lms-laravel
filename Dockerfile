# Dockerfile

# --- Stage 1: Build Frontend Assets ---
FROM node:22-alpine AS frontend

WORKDIR /app

COPY package*.json ./
RUN npm ci

COPY . .
RUN npm run build

# --- Stage 2: Application Runtime ---
FROM php:8.3-fpm

ARG INSTALL_DEV=0

ENV BUILD_DEPS="libpng-dev libjpeg62-turbo-dev libfreetype6-dev libxml2-dev libonig-dev libzip-dev libpq-dev"

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        nginx \
        supervisor \
        curl \
        ca-certificates \
        libpng16-16t64 \
        libjpeg62-turbo \
        libfreetype6 \
        libxml2 \
        libpq5 \
        default-mysql-client \
        postgresql-client \
        $BUILD_DEPS; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" pdo pdo_mysql pdo_pgsql bcmath opcache zip gd; \
    ZIP_SO="$(php -r 'echo ini_get("extension_dir");')/zip.so"; \
    ldd "$ZIP_SO" || true; \
    ZIP_RUNTIME_PKGS="$(dpkg-query -S "$ZIP_SO" 2>/dev/null | cut -d: -f1 | tr '\n' ' ')"; \
    LIBZIP_PKG="$(apt-cache depends libzip-dev 2>/dev/null | awk '/Depends: libzip[0-9]+/{print $2; exit}')"; \
    apt-mark manual nginx supervisor curl ca-certificates libpq5 default-mysql-client postgresql-client ${LIBZIP_PKG:-} ${ZIP_RUNTIME_PKGS:-}; \
    apt-get purge -y --auto-remove $BUILD_DEPS; \
    rm -rf /var/lib/apt/lists/*; \
    which pg_dump mysqldump; \
    php -r 'if (!extension_loaded("zip")) { fwrite(STDERR, "ext-zip failed to load\n"); exit(1); }'

# Ensure PHP-FPM listens on 127.0.0.1:9000 and disables noisy access logs
RUN sed -i 's|^listen = .*|listen = 127.0.0.1:9000|g' /usr/local/etc/php-fpm.d/www.conf \
    && sed -i 's|^access.log = .*|access.log = /dev/null|g' /usr/local/etc/php-fpm.d/www.conf \
    && sed -i 's|^access.log = .*|access.log = /dev/null|g' /usr/local/etc/php-fpm.d/docker.conf \
    && echo "access.log = /dev/null" >> /usr/local/etc/php-fpm.d/zz-docker.conf

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .
COPY --from=frontend /app/public/build ./public/build

RUN set -eux; \
    php -v; \
    php -m; \
    if [ "$INSTALL_DEV" = "1" ]; then \
        composer install --optimize-autoloader --no-interaction --prefer-dist; \
    else \
        composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist; \
    fi

RUN mkdir -p /var/www/html/storage/logs \
             /var/www/html/storage/framework/cache/data \
             /var/www/html/storage/framework/sessions \
             /var/www/html/storage/framework/views \
             /var/www/html/storage/app/private \
             /var/www/html/storage/app/backups \
             /var/www/html/bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

RUN rm -f /etc/nginx/sites-enabled/default /etc/nginx/conf.d/*.conf
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

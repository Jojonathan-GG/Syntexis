# syntax=docker/dockerfile:1

# Build-only stage: the Vite build imports Ziggy from the vendor directory
# (resources/js/app.js), so the assets stage needs vendor/tightenco present.
# Defined first because the assets stage copies from it.
FROM composer:2 AS composer-deps
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --ignore-platform-reqs

FROM node:22.22.2-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=composer-deps /app/vendor/tightenco /app/vendor/tightenco
RUN npm run build

FROM composer:2 AS composer-bin

FROM php:8.4-fpm-alpine
ENV COMPOSER_ALLOW_SUPERUSER=1

# PHP extensions needed by Laravel 13, Cashier, and the Postgres connection.
RUN apk add --no-cache \
        $PHPIZE_DEPS \
        nginx \
        supervisor \
        gettext \
        git \
        unzip \
        libpq-dev \
        icu-dev \
        oniguruma-dev \
        libzip-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql pgsql bcmath intl zip gd mbstring pcntl opcache \
    && rm -rf /tmp/pear

COPY --from=composer-bin /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader --no-scripts \
    && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache storage/framework/testing storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build

# Composer ran before the app source existed, so rebuild the package manifest
# now that artisan is present.
RUN php artisan package:discover --ansi

# PHP-FPM clears environment variables by default; Laravel needs PORT/DB_URL/etc.
RUN grep -q '^clear_env' /usr/local/etc/php-fpm.d/www.conf \
        && sed -i 's/^clear_env.*/clear_env = no/' /usr/local/etc/php-fpm.d/www.conf \
        || echo 'clear_env = no' >> /usr/local/etc/php-fpm.d/www.conf

COPY <<'NGINX' /etc/nginx/nginx.conf.template
# Complete config: replaces the distribution one so the server block's
# location is not at the mercy of Alpine's include layout.
worker_processes auto;
user nginx;
error_log /dev/stderr warn;
pid /tmp/nginx.pid;

events {
    worker_connections 1024;
}

http {
    include /etc/nginx/mime.types;
    default_type application/octet-stream;
    access_log /dev/stdout;
    sendfile on;
    keepalive_timeout 65;
    client_max_body_size 20M;
    gzip off;

    server {
        listen ${PORT};
        server_name _;
        root /var/www/html/public;
        index index.php;

        location / {
            try_files $uri $uri/ /index.php?$query_string;
        }

        # SSE chat streaming must not be buffered.
        location ~ \.php$ {
            include fastcgi_params;
            fastcgi_pass 127.0.0.1:9000;
            fastcgi_index index.php;
            fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
            fastcgi_buffering off;
            fastcgi_read_timeout 300;
        }

        location ~ /\.(?!well-known) {
            deny all;
        }
    }
}
NGINX

COPY <<'SUPERVISOR' /etc/supervisor/conf.d/supervisord.conf
[supervisord]
nodaemon=true
user=root
logfile=/dev/null
pidfile=/tmp/supervisord.pid

[program:php-fpm]
command=php-fpm -F
autorestart=true
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0

[program:nginx]
command=nginx -g "daemon off;"
autorestart=true
stdout_logfile=/dev/stdout
stdout_logfile_maxbytes=0
stderr_logfile=/dev/stderr
stderr_logfile_maxbytes=0
SUPERVISOR

COPY <<'ENTRYPOINT' /usr/local/bin/entrypoint
#!/bin/sh
set -e

cd /var/www/html
export PORT="${PORT:-10000}"
envsubst '${PORT}' < /etc/nginx/nginx.conf.template > /etc/nginx/nginx.conf
rm -f /etc/nginx/http.d/default.conf /etc/nginx/conf.d/default.conf

php artisan migrate --force
php artisan config:cache

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
ENTRYPOINT

RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 10000
CMD ["/usr/local/bin/entrypoint"]

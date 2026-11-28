# syntax=docker/dockerfile:1.7
#
# Drive Central - imagens "app" (PHP-FPM + Laravel + Rclone) e "web" (Nginx).
# Todas as imagens base têm versão fixada (nunca "latest").
#
# Estágios de build (Composer/Vite) usam Debian; a imagem final usa Alpine
# (bem menor). Vendor e assets são arquivos independentes de plataforma.

ARG PHP_BUILD_IMAGE=php:8.5.13-cli-trixie
ARG PHP_RUNTIME_IMAGE=php:8.5.13-fpm-alpine3.24
ARG NODE_IMAGE=node:22.23.5-trixie-slim
ARG COMPOSER_IMAGE=composer:2.8.12
ARG NGINX_IMAGE=nginx:1.30.8-alpine

FROM ${NODE_IMAGE} AS node
FROM ${COMPOSER_IMAGE} AS composer

# ---------------------------------------------------------------------------
# Dependências PHP (sem pacotes de desenvolvimento)
# ---------------------------------------------------------------------------
FROM ${PHP_BUILD_IMAGE} AS vendor
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-req=ext-*
COPY . .
RUN set -eux; \
    rm -f bootstrap/cache/*.php; \
    composer dump-autoload --optimize --no-dev --no-interaction; \
    php artisan package:discover --ansi

# ---------------------------------------------------------------------------
# Build do frontend (Vite). O plugin Wayfinder precisa do PHP/artisan.
# ---------------------------------------------------------------------------
FROM vendor AS assets
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
RUN npm ci --no-audit --no-fund && npm run build && rm -rf node_modules

# ---------------------------------------------------------------------------
# Runtime: PHP-FPM (Alpine) + extensões + Rclone
# ---------------------------------------------------------------------------
FROM ${PHP_RUNTIME_IMAGE} AS app

ARG RCLONE_RELEASE=v1.76.0
# SHA-256 oficial de rclone-v1.76.0-linux-amd64.zip (downloads.rclone.org/v1.76.0/SHA256SUMS)
ARG RCLONE_SHA256=b00f00b3266c3764413afe599d3ec316f6f43b3e0ea8a0bc1d186d2133e46df7
ARG PHPREDIS_VERSION=6.3.0

# No PHP 8.5 o OPcache é embutido (não se instala como extensão).
# Pacotes de compilação ficam num grupo virtual e são removidos no fim.
RUN set -eux; \
    apk add --no-cache bash ca-certificates mariadb-client mariadb-connector-c libzip icu-libs; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS linux-headers libzip-dev icu-dev curl unzip; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql zip intl pcntl bcmath; \
    pecl install "redis-${PHPREDIS_VERSION}"; \
    docker-php-ext-enable redis; \
    curl -fsSLo /tmp/rclone.zip "https://downloads.rclone.org/${RCLONE_RELEASE}/rclone-${RCLONE_RELEASE}-linux-amd64.zip"; \
    echo "${RCLONE_SHA256}  /tmp/rclone.zip" | sha256sum -c -; \
    unzip -j /tmp/rclone.zip "rclone-${RCLONE_RELEASE}-linux-amd64/rclone" -d /usr/local/bin; \
    chmod 0755 /usr/local/bin/rclone; \
    rm -rf /tmp/rclone.zip /tmp/pear /usr/src/php*; \
    apk del --no-network .build-deps; \
    php -m | grep -qi "zend opcache"; \
    for ext in pdo_mysql zip intl pcntl bcmath redis; do php -m | grep -qx "$ext"; done; \
    rclone version; \
    mariadb-dump --version; \
    # Autenticação padrão do MySQL 8.4 (sem ela o backup falha).
    test -f /usr/lib/mariadb/plugin/caching_sha2_password.so

WORKDIR /var/www/html

COPY --from=vendor --chown=www-data:www-data /app /var/www/html
COPY --from=assets --chown=www-data:www-data /app/public/build /var/www/html/public/build
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-drivecentral.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-drivecentral.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/drivecentral-entrypoint
COPY --chmod=0755 docker/init-secrets.sh /usr/local/bin/drivecentral-init
COPY --chmod=0755 docker/dc-artisan.sh /usr/local/bin/dc-artisan

RUN set -eux; \
    sed -i 's/\r$//' /usr/local/bin/drivecentral-entrypoint /usr/local/bin/drivecentral-init /usr/local/bin/dc-artisan; \
    rm -rf /var/www/html/.env /var/www/html/node_modules /var/www/html/tests; \
    mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; \
    chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENTRYPOINT ["drivecentral-entrypoint"]
CMD ["php-fpm", "-F"]

# ---------------------------------------------------------------------------
# Nginx (único serviço com porta publicada, apenas em 127.0.0.1)
# ---------------------------------------------------------------------------
FROM ${NGINX_IMAGE} AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=assets /app/public /var/www/html/public
RUN rm -f /var/www/html/public/hot

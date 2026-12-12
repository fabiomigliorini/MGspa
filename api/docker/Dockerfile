FROM php:8.3-fpm-alpine

WORKDIR /opt/www/MGspa/api

# Pacotes do sistema (PostgreSQL + libs nativas + utilitários)
RUN apk upgrade --update --no-cache && \
    apk add --no-cache \
        bash \
        coreutils \
        autoconf \
        build-base \
        postgresql-dev \
        libxml2-dev \
        libpng \
        libpng-dev \
        jpeg-dev \
        libwebp-dev \
        libzip-dev \
        icu-dev \
        zip \
        unzip \
        git \
        curl \
        tesseract-ocr \
        tesseract-ocr-data-por \
        zbar \
        imagemagick \
        tzdata

# Composer
RUN curl -sS https://getcomposer.org/installer | php -- \
    --install-dir=/usr/local/bin --filename=composer

# Extensões PHP
# WebP: os tamanhos da midia saem em webp (TASK-82)
RUN docker-php-ext-configure gd --with-jpeg --with-webp && \
    docker-php-ext-install pdo pdo_pgsql pgsql gd zip intl bcmath soap

# Extensão Redis (phpredis) — usada por SESSION_DRIVER=redis e CACHE_STORE=redis
RUN apk add --no-cache --virtual .build-deps-redis linux-headers && \
    pecl install redis && \
    docker-php-ext-enable redis && \
    apk del .build-deps-redis

# Limites de memória + OPcache
COPY docker/php-custom.ini /usr/local/etc/php/conf.d/99-custom.ini

# Pool do PHP-FPM — sobrescreve o pm.max_children = 5 da imagem oficial.
# Prefixo zzz- para carregar depois de www.conf e zz-docker.conf.
COPY docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zzz-pool.conf

CMD ["php-fpm"]

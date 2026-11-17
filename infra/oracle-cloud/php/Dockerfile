FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    curl-dev \
    ffmpeg \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    oniguruma-dev \
    postgresql-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        pdo_pgsql \
        mysqli \
        mbstring \
        curl \
        gd \
        zip \
        opcache

WORKDIR /var/www/html

FROM php:8.4.29-fpm-trixie@sha256:5361cdab417e1b2b01e23634a5e093b12ad3a8c1fbcac4ee9e0e954fad2ba5d7

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    && rm -rf /var/lib/apt/lists/*

# Configure and install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        xml

# Install Redis extension
RUN pecl install redis-6.4.0 && docker-php-ext-enable redis

# Install Composer
COPY --from=composer:2.11.4@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Not as root. The vendor volume takes over the owner of this folder when it is first made.
ENV HOME=/tmp COMPOSER_HOME=/tmp/composer
RUN mkdir -p vendor && chown www-data:www-data . vendor
USER www-data

FROM php:8.3-apache

# OS packages and libraries required by Drupal's PHP extensions
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    default-mysql-client \
    libpng-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    libfreetype6-dev \
    libicu-dev \
    libxml2-dev \
    libzip-dev \
    libonig-dev \
    && rm -rf /var/lib/apt/lists/*

# PHP 8.3 extensions required by Track 3
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        gd \
        intl \
        mbstring \
        pdo_mysql \
        mysqli \
        xml \
        zip \
        opcache

# Enable clean URLs in Apache
RUN a2enmod rewrite

# Point Apache root to /var/www/html/web (where Drupal puts index.php)
ENV APACHE_DOCUMENT_ROOT=/var/www/html/web
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Install Composer v2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
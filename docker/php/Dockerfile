FROM php:8.4-cli

# libjpeg/libwebp/libfreetype must be present *before* gd is built, otherwise
# GD compiles without them and `imagejpeg()` etc. are missing at runtime — which
# silently breaks anything faking an image upload (UploadedFile::fake()->image()).
RUN apt-get update && apt-get install -y \
    git unzip libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev \
    libpq-dev libicu-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install pdo_pgsql zip gd intl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /var/www/html

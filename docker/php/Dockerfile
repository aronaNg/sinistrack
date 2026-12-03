FROM php:8.4-fpm

ARG HOST_UID=1000
ARG HOST_GID=1000

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath pcntl zip gd intl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# Aligne www-data sur ton utilisateur : pas de problèmes de droits sur les fichiers montés
RUN usermod -u ${HOST_UID} www-data && groupmod -g ${HOST_GID} www-data

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY php.ini $PHP_INI_DIR/conf.d/zz-sinistrack.ini

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /var/www/html


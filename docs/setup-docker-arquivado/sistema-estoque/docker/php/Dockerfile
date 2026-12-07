FROM php:8.3-fpm-alpine

# UID/GID do usuario do Ubuntu: os arquivos criados no bind mount ficam com o dono certo.
ARG UID=1000
ARG GID=1000

# mbstring ja vem no nucleo da imagem oficial: nao entra no docker-php-ext-install.
# icu-data-full: sem ele o intl ignora pt_BR (datas, R$) e cai para ingles.
RUN apk add --no-cache icu-dev icu-data-full libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev \
        postgresql-dev tzdata curl git unzip shadow \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql pgsql zip gd bcmath opcache exif \
    && groupmod -o -g "${GID}" www-data \
    && usermod -o -u "${UID}" -g "${GID}" www-data \
    && printf 'upload_max_filesize=16M\npost_max_size=20M\n' > /usr/local/etc/php/conf.d/uploads.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV TZ=America/Sao_Paulo \
    COMPOSER_HOME=/tmp/composer

WORKDIR /var/www/html

FROM dunglas/frankenphp:php8.5-alpine

LABEL maintainer="Menai"

WORKDIR /app

RUN apk add --no-cache \
    postgresql-dev \
    oniguruma-dev \
    libxml2-dev \
    zip \
    unzip \
    git \
    curl

RUN printf "upload_max_filesize=32M\npost_max_size=32M\nmemory_limit=512M\n" \
    > /usr/local/etc/php/conf.d/limits.ini

RUN install-php-extensions \
    pdo_pgsql \
    mbstring \
    xml \
    zip \
    bcmath \
    intl \
    redis \
    opcache \
    pcntl \
    sockets

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts \
    || (echo "composer install failed, retrying in 15s..." && sleep 15 \
        && composer install --no-dev --optimize-autoloader --no-interaction --no-scripts)

RUN chmod +x /app/docker/production/start.sh \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache

EXPOSE 80

CMD ["sh", "/app/docker/production/start.sh"]

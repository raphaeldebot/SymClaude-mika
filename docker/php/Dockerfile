# Image PHP-FPM de développement (aucun Node.js : front géré par AssetMapper).
FROM php:8.5-fpm

ARG USER_UID=1000
ARG USER_GID=1000

# opcache est intégré au cœur de PHP depuis 8.5 : pas d'installation séparée.
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-dev.ini

# Utilisateur aligné sur l'UID/GID de l'hôte WSL : évite les fichiers appartenant à root.
RUN groupadd --gid ${USER_GID} app 2>/dev/null || true \
    && useradd --uid ${USER_UID} --gid ${USER_GID} --create-home --shell /bin/bash app 2>/dev/null || true \
    && sed -i 's/^user = .*/user = app/; s/^group = .*/group = app/' /usr/local/etc/php-fpm.d/www.conf

USER app
WORKDIR /var/www/html

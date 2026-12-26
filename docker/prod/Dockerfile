# syntax=docker/dockerfile:1
# Images de préproduction / production. Contexte de build : racine du dépôt.
# Cibles : « app » (php-fpm, worker, migrations) et « web » (nginx). Aucun Node.js, aucun secret.
# Étiquettes précises (à relever périodiquement) : une reconstruction ne change pas de version par surprise.

FROM php:8.5.14-fpm-trixie AS base

# Mêmes extensions que docker/php/Dockerfile, plus pcntl (arrêt propre du worker sur SIGTERM).
# Les paquets de compilation sont retirés ensuite (recette des images officielles PHP).
RUN set -eux; \
    manuels="$(apt-mark showmanual)"; \
    apt-get update; \
    apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev; \
    docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype; \
    docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip pcntl; \
    apt-mark auto '.*' > /dev/null; \
    apt-mark manual $manuels > /dev/null; \
    find /usr/local -type f -executable -exec ldd '{}' ';' \
        | awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) next; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
        | sort -u | xargs -r dpkg-query --search | awk 'sub(":$", "", $1) { print $1 }' | sort -u | xargs -r apt-mark manual > /dev/null; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
    rm -rf /var/lib/apt/lists/*; \
    php -r 'foreach (["intl", "pdo_mysql", "gd", "zip", "pcntl"] as $e) { extension_loaded($e) || exit(1); }'; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

ENV APP_ENV=prod APP_DEBUG=0


# Construction de l'application (Composer n'est pas repris dans l'image finale).
FROM base AS build

COPY --from=composer:2.11.4 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
RUN set -eux; \
    composer dump-autoload --no-dev --optimize; \
    composer dump-env prod; \
    php bin/console importmap:install; \
    php bin/console assets:install public; \
    php bin/console asset-map:compile; \
    php bin/console cache:warmup; \
    rm -rf var/log var/share var/sessions


FROM base AS app

COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-prod.ini"
COPY docker/prod/php-fpm.conf /usr/local/etc/php-fpm.d/zz-prod.conf
COPY --chmod=0755 docker/prod/entrypoint.sh /usr/local/bin/entrypoint-sylphea

RUN set -eux; \
    groupadd --gid 1000 app; \
    useradd --uid 1000 --gid 1000 --create-home --shell /bin/bash app; \
    sed -i '/^user = /d; /^group = /d' /usr/local/etc/php-fpm.d/www.conf

# Code possédé par root (non modifiable par l'application).
COPY --from=build /var/www/html /var/www/html

# L'image de base laisse /var/www/html inscriptible par tous : retour à root, 755.
# Seuls dossiers inscriptibles. var/cache doit le rester : VichUploader y écrit ses métadonnées au
# premier usage (erreur 500 sinon). Ils existent dans l'image avec le bon propriétaire : un volume nommé
# vide en hérite au premier démarrage.
RUN set -eux; \
    chown root:root /var/www/html; \
    chmod 755 /var/www/html; \
    mkdir -p var/cache var/log var/share var/sessions public/uploads/products public/media; \
    chown -R app:app var public/uploads public/media

USER app
ENTRYPOINT ["entrypoint-sylphea"]
CMD ["php-fpm"]


FROM nginx:1.30.9-alpine AS web

# Seules nos variables sont substituées dans les gabarits (les « $uri » de nginx restent intacts).
ENV NGINX_ENVSUBST_FILTER="^(PROXY_CIDR|HSTS_MAX_AGE)$" \
    HSTS_MAX_AGE=86400

RUN rm /etc/nginx/conf.d/default.conf
COPY docker/nginx/templates/ /etc/nginx/templates/
COPY --from=app /var/www/html/public /var/www/html/public
# Mêmes points de montage et même UID que « app » (volumes partagés).
RUN mkdir -p /var/www/html/public/uploads/products /var/www/html/public/media \
    && chown -R 1000:1000 /var/www/html/public/uploads /var/www/html/public/media

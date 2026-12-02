FROM php:8.5-fpm-alpine

# Bibliothèques d'exécution conservées ; en-têtes et outils de compilation supprimés après la build.
# icu-data-full : sans lui, ICU sur Alpine ne connaît que l'anglais (dates « Wednesday » au lieu de « mercredi »).
RUN apk add --no-cache icu-libs icu-data-full libzip \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip pcntl \
 && apk del .build-deps

# Opcache est intégré à PHP 8.5 : aucune extension à installer.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/app

# Niveau 5 : installation automatique au démarrage du conteneur php (voir entrypoint.sh).
COPY entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

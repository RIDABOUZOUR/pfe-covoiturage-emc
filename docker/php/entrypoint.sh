#!/bin/sh
# Niveau 5 : `docker compose up` installe et lance l'application complète, sans autre commande.
# Idempotent : relancer le conteneur ne recrée ni le .env, ni les données de démonstration.
# Seul le conteneur php (commande php-fpm) installe ; le worker attend qu'il soit prêt (healthcheck).
set -e

if [ "$1" = "php-fpm" ]; then
    cd /var/www/app
    # Le healthcheck lit ce marqueur : on le retire tant que l'installation n'est pas finie.
    rm -f var/.installed

    if [ ! -f .env ]; then
        echo "[install] .env absent : copie de .env.example"
        cp .env.example .env
    fi

    # APP_SECRET est vide dans le modèle : on en génère un, dans .env.local (jamais commité).
    if ! grep -qsE '^APP_SECRET=.+' .env .env.local; then
        echo "[install] génération d'APP_SECRET dans .env.local"
        echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')" >> .env.local
    fi

    if [ ! -f vendor/autoload_runtime.php ]; then
        echo "[install] composer install (quelques minutes la première fois)"
        composer install --no-interaction --prefer-dist --no-progress
    else
        php bin/console importmap:install --no-interaction
    fi

    echo "[install] migrations"
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    echo "[install] données de démonstration"
    php bin/console app:demo:load --no-interaction

    mkdir -p var
    touch var/.installed
    echo "[install] prêt : http://127.0.0.1:8080"
fi

exec docker-php-entrypoint "$@"

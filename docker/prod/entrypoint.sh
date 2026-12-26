#!/bin/sh
# Point d'entrée de l'image applicative (php-fpm, worker, migrations) : calcule TRUSTED_HOSTS à partir
# de DOMAINE puis refuse de démarrer si l'environnement est incohérent.
set -eu

domaine=${DOMAINE:-}
case "$domaine" in
    ''|*[!A-Za-z0-9.-]*|.*|*.)
        echo "ECHEC : DOMAINE doit être un nom d'hôte seul (ex. preprod.example.org), sans https:// ni « / » ni port." >&2
        exit 1
        ;;
esac

# Expression régulière ancrée, points échappés.
TRUSTED_HOSTS="^$(printf '%s' "$domaine" | sed 's/\./\\./g')\$"
export TRUSTED_HOSTS

sh /var/www/html/bin/verifier-prod.sh

exec docker-php-entrypoint "$@"

#!/bin/sh
# Donne à l'utilisateur applicatif les droits sur les bases de test (<nom>_test, <nom>_test<token>).
# Exécuté uniquement à la création du volume de données (docker-entrypoint-initdb.d).
# Variables MARIADB_* fournies par l'image mariadb.
mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
GRANT ALL PRIVILEGES ON \`${MARIADB_DATABASE}\_test%\`.* TO '${MARIADB_USER}'@'%';
FLUSH PRIVILEGES;
SQL

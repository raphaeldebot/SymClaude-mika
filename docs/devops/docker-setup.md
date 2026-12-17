# Stack Docker de développement

Stack de **développement uniquement** (`compose.yaml`, projet Compose `pipeaux`). Elle ne doit pas servir en préproduction ni en production : les mots de passe, `APP_SECRET` et les réglages PHP de `docker/php/` sont des valeurs de dev. La préproduction sera traitée dans `docs/devops/vps-preprod.md` (à rédiger, étape 13 de `PLAN.md`).

Tout le travail passe par les conteneurs : `docker compose exec php ...` pour PHP, Composer et la console Symfony.

## 1. Services

| Service | Image / build | Ports publiés (hôte) | Rôle |
| --- | --- | --- | --- |
| `nginx` | `nginx:1.27-alpine` | `127.0.0.1:8000:80` | Front controller Symfony, sert `public/` et `/uploads/products/`, transmet le PHP à `php:9000`. |
| `php` | `docker/php/Dockerfile` (`php:8.5-fpm`) | aucun | PHP-FPM, Composer, console Symfony. Utilisateur `app` (UID/GID 1000 par défaut). |
| `worker` | même image que `php` | aucun | Consommateur Messenger : `php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M`. |
| `database` | `mariadb:11.4` | `127.0.0.1:${DB_PORT:-3306}:3306` | Base de l'application et des tests. Healthcheck `healthcheck.sh --connect --innodb_initialized`. |
| `phpmyadmin` | `phpmyadmin:5` | `127.0.0.1:8080:80` | Administration SQL (serveur `database`, envoi jusqu'à 64 M). |
| `mailer` | `axllent/mailpit:latest` | `127.0.0.1:8025:8025` | Interface web Mailpit. Le SMTP (1025) n'est pas publié : seuls les conteneurs y accèdent. |

Adresses dans le navigateur :

- site : `http://localhost:8000` (catalogue, back-office sur `http://localhost:8000/admin`) ;
- phpMyAdmin : `http://localhost:8080` ;
- Mailpit : `http://localhost:8025`.

Tous les ports publiés (Nginx 8000, phpMyAdmin 8080, Mailpit 8025, MariaDB) sont liés à `127.0.0.1` : aucun service n'est joignable depuis le réseau local.

Dépendances de démarrage : `php` attend `database` en bonne santé ; `worker` attend `database` en bonne santé et `mailer` démarré ; `phpmyadmin` attend `database` en bonne santé. `nginx` ne dépend que du démarrage du conteneur `php` ; la résolution dynamique de `php:9000` (`resolver 127.0.0.11`) évite qu'il échoue si PHP n'est pas encore prêt.

## 2. Volumes

| Volume | Montage | Contenu |
| --- | --- | --- |
| bind `.` | `nginx` (lecture seule) et `php`, `worker` (`/var/www/html`) | Code source. |
| `vendor_data` (nommé) | `/var/www/html/vendor` (`php`, `worker`) | Dépendances Composer, hors du bind mount lent sous Windows. |
| `var_data` (nommé) | `/var/www/html/var` (`php`, `worker`) | Cache et logs Symfony. |
| `database_data` (nommé) | `/var/lib/mysql` | Données MariaDB. |
| `./docker/database/initdb.d` | `/docker-entrypoint-initdb.d` (lecture seule) | Script qui accorde à l'utilisateur applicatif les bases `<nom>_test*`. Il ne s'exécute qu'à la **création** du volume `database_data`. |

Le dossier `vendor/` local (Windows) n'est plus utilisé : voir [performance-dev.md](performance-dev.md).

Variables lues par `compose.yaml` (toutes facultatives, valeurs de dev par défaut) : `USER_UID`, `USER_GID` (build de `php` et `worker`), `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `DB_PORT`. Les surcharger via l'environnement de l'hôte ou un fichier `.env.local` (non versionné). Les conteneurs reçoivent `DATABASE_URL` (hôte `database`, MariaDB 11.4) et `MAILER_DSN=smtp://mailer:1025`, qui l'emportent sur les fichiers `.env`.

## 3. Démarrage

À lancer depuis la racine du dépôt (sous Windows, via WSL) :

```bash
# Première mise en place
docker compose build php worker
docker compose up -d
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n
```

- `doctrine:fixtures:load` recharge les données de démonstration (comportement par défaut de DoctrineFixturesBundle : les tables sont vidées avant chargement). Comptes créés : `admin@example.com` / `admin` (`ROLE_ADMIN`) et `client@example.com` / `client`.
- Si le port 3306 de l'hôte est déjà utilisé, choisir un autre port : `DB_PORT=3307 docker compose up -d`.
- Après un changement du `Dockerfile` : `docker compose build php worker` puis `docker compose up -d`.
- Arrêt : `docker compose stop` (les volumes sont conservés) ; `docker compose down` supprime les conteneurs et le réseau, pas les volumes.

## 4. Commandes utiles

Toutes les commandes Symfony et Composer s'exécutent dans le conteneur `php` :

```bash
# Dépendances
docker compose exec php composer install
docker compose exec php composer require <paquet>

# Contrôles
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/

# Analyse statique (PHPStan niveau 6 sur src/, nécessite le conteneur dev compilé : var/cache/dev)
docker compose exec php composer phpstan

# Base de données (migrations uniquement, jamais schema:update --force)
docker compose exec php php bin/console make:migration
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n

# Workflow de commande
docker compose exec php php bin/console workflow:dump order_process

# Tests
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Controller/PaiementControllerTest.php
docker compose exec php php bin/phpunit --filter nomDeLaMethode

# Cache
docker compose exec php php bin/console cache:clear

# Journaux
docker compose exec php tail -f var/log/dev.log
docker compose logs -f worker
```

Les tests utilisent une base `<nom>_test<token>` : l'utilisateur applicatif doit y avoir accès (script `initdb.d`, §2).

## 5. Worker et emails

Les emails de confirmation ne partent pas pendant la requête : ils sont placés dans la table `messenger_messages` (même transaction que le paiement, voir [overview.md](../architecture/overview.md#9-messagerie--outbox-doctrine-et-worker)) puis envoyés par `worker`.

- Vérifier que le worker tourne : `docker compose ps worker`, puis `docker compose logs -f worker`.
- Après une modification de code ou de gabarit d'email : `docker compose restart worker` (le processus consumer charge le code au démarrage et ne le relit pas ensuite).
- Un email absent de Mailpit a deux causes possibles : worker arrêté, ou message en échec (transport `failed`, consultable dans phpMyAdmin).

## 6. Dépannage

| Symptôme | Cause et solution |
| --- | --- |
| Le conteneur `php` voit un dossier vide après un redémarrage de WSL | Montage bind obsolète. Exécuter `docker compose up -d --force-recreate php nginx`. |
| Erreur de classe ou de dépendance manquante après un `git pull` | `vendor/` est un volume nommé : `docker compose exec php composer install`. |
| Comportement étrange après une modification (cache, conteneur) | `docker compose exec php php bin/console cache:clear`. Réinitialisation complète de `vendor` et `var` : voir [performance-dev.md](performance-dev.md#première-mise-en-place--reconstruction). |
| `Port is already allocated` sur 3306 | Utiliser `DB_PORT=3307 docker compose up -d`. |
| Accès refusé sur une base `*_test*` | Le script `initdb.d` ne s'exécute qu'à la création du volume `database_data`. Pour un volume existant, accorder les droits à la main depuis phpMyAdmin ou recréer le volume (perte des données de dev). |
| Route `/paiement-factice/...` en 404 | La banque factice est désactivée : `PAIEMENT_FACTICE_AUTORISE=false` (valeur de `.env`). Elle est active dans `.env.dev`. |
| Images produits absentes | `public/uploads/` n'est pas versionné : les images de démo sont générées par les fixtures. Recharger les fixtures. |
| Mailpit vide | Voir §5 (worker). Mailpit est sur `http://localhost:8025`, le SMTP interne sur `mailer:1025`. |
| Modification de code non visible | Attendre 2 s (revalidation OPcache), rafraîchir. Si ce n'est pas suffisant : `docker compose restart php nginx`. |

Pour les réglages de performance du bind mount Windows (volumes nommés, OPcache, pool php-fpm, canal `doctrine` exclu du journal), voir [performance-dev.md](performance-dev.md). Compression gzip et en-têtes de cache de nginx (`/assets/`, `/media/cache/`, `/uploads/products/`), mesures avant/après et options pour la cause racine (9p + debug) : [performance-sylphea.md](performance-sylphea.md). Après une modification de `docker/nginx/default.conf` : `docker compose exec nginx nginx -t && docker compose exec nginx nginx -s reload`.

## 7. Base de test et PHPUnit

- La base de test est `<nom>_test<token>` (`config/packages/doctrine.yaml`, `dbname_suffix`) : `app_test` sans `TEST_TOKEN`. Foundry (`ResetDatabase`, `reset.mode: auto` dans `config/packages/zenstruck_foundry.yaml`) la réinitialise pour les tests qui l'utilisent.
- **Un seul agent ou processus à la fois sur la base de test.** Deux suites lancées en même temps, ou une suite pendant un `doctrine:fixtures:load --env=test`, se détruisent mutuellement (réinitialisation du schéma en cours d'exécution). Vérifier qu'aucun `phpunit` ne tourne avant d'en lancer un autre.
- Après un changement de signature (constructeur d'un service, composant Live, route, paramètre de configuration), vider le cache de test avant de relancer les tests :

```bash
docker compose exec php php bin/console cache:clear --env=test
docker compose exec php php bin/phpunit
```

- Ne pas piper la sortie de PHPUnit vers `head` : la fermeture du tube interrompt le run et peut laisser la base de test dans un état partiel. Lire la sortie complète (la suite dure plusieurs minutes), ou filtrer par `--filter` ou par fichier.

## 8. Données de démonstration : illustrations

La commande `app:illustrations:regenerer` remplace les illustrations GD « v4 » des produits de démonstration par le rendu « v5 », sans recharger les fixtures (`src/Command/RegenererIllustrationsCommand.php`).

```bash
# Simulation (par défaut) : liste les produits concernés, n'écrit rien
docker compose exec php php bin/console app:illustrations:regenerer
docker compose exec php php bin/console app:illustrations:regenerer --dry-run

# Application : écrit les nouveaux fichiers et met à jour la base
docker compose exec php php bin/console app:illustrations:regenerer --force
```

- Ne concerne que les produits dont `image_filename` est exactement le nom v4 produit pour leur nom. Une image envoyée par l'administration n'est jamais touchée, et les autres produits sont comptés et laissés en place.
- Le nouveau fichier est écrit à côté de l'ancien dans `public/uploads/products/` (ignoré par git). **Les anciens fichiers ne sont jamais supprimés** : ils peuvent encore servir aux instantanés des commandes. Leur nettoyage est manuel.
- Seule la colonne `image_filename` est modifiée, dans une transaction (`UPDATE … WHERE image_filename = :ancien`) : ni `updated_at`, ni prix, ni stock, ni commandes.
- Refus en `APP_ENV=prod`. Les options `--force` et `--dry-run` sont incompatibles.
- Les miniatures Liip des nouvelles images sont créées au premier affichage.

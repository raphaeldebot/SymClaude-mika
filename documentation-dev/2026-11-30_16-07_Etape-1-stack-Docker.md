# Étape 1 — Stack Docker de dev

- **Date** : 2026-11-30 16:07
- **Branche** : feature/02-docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| devops | sonnet | Création de `compose.yaml` et `docker/` ; build et démarrage de la stack, contrôles de base — OK |
| verificateur | haiku | Contrôles Docker OK ; lints Symfony et PHPUnit non exécutables (squelette absent) |

**Échecs et reprises** : premier build en échec dans `devops` (`docker-php-ext-install opcache` impossible : OPcache est intégré au cœur de PHP 8.5). L'agent a corrigé le problème lui-même ; OPcache reste actif.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé
- `.gitignore` — modifié (ajout de `/compose.override.yaml`)
- `PLAN.md` — modifié (étape 1 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `compose.yaml` (projet `pipeaux`) :
  - `nginx` (1.27-alpine, port 8000) ;
  - `php` (build local, PHP 8.5.13-fpm) ;
  - `database` (MariaDB 11.4) : volume nommé `database_data`, healthcheck `healthcheck.sh --connect --innodb_initialized`, port 3306 exposé ;
  - `phpmyadmin` (port 8080) ;
  - `mailer` (Mailpit) : interface sur le port 8025, SMTP 1025 interne.
- `depends_on` avec `service_healthy` sur la base pour `php` et `phpmyadmin`. Identifiants de dev en `${VAR:-défaut}`, sans aucun secret réel.
- `DATABASE_URL` et `MAILER_DSN` injectés dans le conteneur `php`.
- Dockerfile PHP :
  - extensions `intl`, `pdo_mysql`, `gd` (jpeg, webp, freetype) et `zip` ; OPcache intégré ;
  - Composer 2, git et unzip installés ;
  - utilisateur `app` en UID/GID 1000 (aligné sur WSL).
  - `imagick` n'est pas installé : `gd` suffit pour LiipImagine, et la compatibilité PECL avec PHP 8.5 est incertaine.
- Nginx :
  - front controller Symfony (seul `index.php` est exécuté) ;
  - `client_max_body_size 20M` ;
  - `/uploads/products/` servi directement ;
  - résolution dynamique de `php:9000`.
- `php.ini` de dev : memory_limit 512M, upload 16M / post 20M, Europe/Paris, OPcache avec revalidation.

## Raison

Étape 1 de `PLAN.md` : disposer de la stack Docker de dev avant de générer le squelette Symfony (étape 2).

## Vérification

`verificateur` : **non exécutable** pour la partie Symfony (`bin/console` et `bin/phpunit` absents, attendu avant l'étape 2). Contrôles Docker **OK** :
- `docker compose config -q` sans erreur ; 5 services Up, avec `database` et `mailer` healthy ;
- extensions PHP présentes ; `nginx -t` OK ;
- connexion PDO de PHP vers MariaDB 11.4.14 OK ;
- HTTP : 8080 → 200, 8025 → 200, 8000 → 404 (attendu sans `public/`).

À revérifier (lints et tests) dès que le squelette existe.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » et « Décisions » (`gd` sans `imagick`).

## Message de commit proposé

```
feat: stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```

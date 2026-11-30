# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-11-30 16:07** — Branche `feature/02-docker`. Étape 1 terminée : stack Docker de dev créée (`compose.yaml`, projet `pipeaux` ; `docker/php/Dockerfile`, `docker/php/php.ini`, `docker/nginx/default.conf`) et démarrée. Les 5 services tournent (`database` et `mailer` healthy), PHP 8.5.13 + MariaDB 11.4.14, et la connexion PDO de PHP vers la base fonctionne. `DATABASE_URL` et `MAILER_DSN` sont déjà injectés dans le conteneur `php`. Le squelette Symfony n'existe pas encore : `localhost:8000` renvoie 404, et les lints et tests ne sont pas exécutables. Prochaine étape : étape 2 (squelette Symfony 7.4 `--webapp`, agent `dev-symfony`). Le dépôt n'est pas vide : générer le squelette dans un sous-dossier temporaire puis le déplacer à la racine.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [ ] Revérifier lints + tests avec `verificateur` dès que le squelette Symfony existe
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Famille d'instruments du catalogue : les **pipeaux** (choix de l'utilisateur, 2026-11-30). Les sous-types / catégories de pipeaux restent à décider (étape 4 de `PLAN.md`) — ne pas les inventer.
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Public cible : passionnés de musique et **collectionneurs** (choix de l'utilisateur, 2026-11-30).
- Langues de la future traduction : **anglais, allemand, néerlandais** (choix de l'utilisateur, 2026-11-30 ; mise en œuvre « Plus tard » dans `PLAN.md`).
- Image PHP : `gd` (jpeg, webp, freetype) pour LiipImagine, sans `imagick` (compatibilité PECL avec PHP 8.5 incertaine). OPcache est intégré au cœur de PHP 8.5 : ne pas le passer à `docker-php-ext-install`. php-fpm tourne sous l'utilisateur `app` (UID/GID 1000, aligné sur WSL) (2026-11-30).

## Points ouverts

- Sous-types / catégories de pipeaux : à décider à l'étape 4 — ne pas inventer.

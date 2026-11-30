# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-11-30 16:24** — Branche `feature/03-symfony-skeleton`. Étape 2 terminée : squelette Symfony 7.4.25 LTS `--webapp` (Doctrine ORM 3.8.0, PHPUnit 13.4.8) généré dans le conteneur `php`, recipe Docker de Flex désactivé (`extra.symfony.docker: false`, notre `compose.yaml` intact). `.env` pointe MariaDB 11.4 et Mailpit ; `declare(strict_types=1);` ajouté à tous les fichiers PHP (sauf `config/reference.php`, généré). `localhost:8000` affiche « Welcome to Symfony! » (404 normal sans route) ; lints et PHPUnit passent (aucun test). Prochaine étape : étape 3 (installation des bundles, agent `dev-symfony`).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Revérifier lints + tests avec `verificateur` dès que le squelette Symfony existe (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-11-30)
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
- `declare(strict_types=1);` : obligatoire dans tout fichier PHP écrit ou maintenu à la main ; les fichiers **auto-générés** par Symfony (ex. `config/reference.php`, réécrit à chaque `cache:clear`) en sont exclus (2026-11-30).

## Points ouverts

- Sous-types / catégories de pipeaux : à décider à l'étape 4 — ne pas inventer.

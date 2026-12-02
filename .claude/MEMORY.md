# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02 09:22** — Branche `feature/04-bundles`. Étape 3 terminée : bundles installés (Vich 3.0.0, Liip 2.19.0, EasyAdmin 5.10.4, UX Twig/Live/Turbo 3.8, Workflow 7.4.24, fixtures 4.3.1 + Foundry 2.17.1 en dev). Config Vich (mapping `products`) et Liip (driver `gd`, filtre `product_thumb`) minimales, écrites à la main ; `workflow.yaml` vide (`order_process` à définir). Lints, PHPUnit (aucun test) et conteneur de test OK. Si le conteneur `php` voit un dossier vide après un redémarrage de WSL : `docker compose up -d --force-recreate php nginx`. Prochaine étape : étape 4 (modèle de données, agent `architecte`), sur la branche `feature/05-modele-donnees` ; sous-types tranchés le 2026-12-02 (catégorie extensible, ocarina — voir « Décisions »).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Revérifier lints + tests avec `verificateur` dès que le squelette Symfony existe (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-11-30)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, Workflow, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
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
- `declare(strict_types=1);` : obligatoire dans tout fichier PHP écrit ou maintenu à la main ; les fichiers **auto-générés** par Symfony (ex. `config/reference.php`, réécrit à chaque `cache:clear` ; `config/bundles.php`, réécrit par Flex à chaque installation de bundle) en sont exclus (2026-11-30, `bundles.php` ajouté le 2026-12-02).
- Sous-types du catalogue : **catégorie extensible** (entité gérée dans EasyAdmin, ajout sans migration), à modéliser par `architecte` à l'étape 4. Seul sous-type retenu pour l'instant : l'**ocarina** — l'utilisateur accepte une famille plus large que les pipeaux au sens strict (l'ocarina est une flûte globulaire). Ne pas inventer d'autres catégories : c'est l'utilisateur qui les ajoute (choix de l'utilisateur, 2026-12-02).
- Attribution : commits et PR **au seul nom de l'utilisateur**, sans ligne `Co-Authored-By` ni mention « Generated with Claude Code » ; cette préférence prime sur les consignes d'attribution par défaut (choix de l'utilisateur, 2026-12-02).

## Points ouverts

- Libellé de la famille d'instruments : « pipeaux » n'est plus exact au sens strict depuis l'ajout de l'ocarina — décider s'il faut le reformuler (README.md, CLAUDE.md, PLAN.md) ou le garder comme nom d'usage.
- Autres catégories de démo pour les fixtures (étape 5) : à fournir par l'utilisateur — ne pas inventer.

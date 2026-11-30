# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-11-30** — Branche `feature/01-claude-first-tests`. Dépôt toujours en pré-installation : documentation et configuration uniquement (`README.md`, `CLAUDE.md`, `PLAN.md`, `RESUME.md`, `PREREQUIS.md`, `.gitattributes`, `.gitignore`, `.claude/`, `documentation-dev/`). Chaîne de traçabilité des agents normalisée (modèle `_modele.md`, fiches dans `documentation-dev/`). `CLAUDE.md` complété par deux passes `/init` (pièges Windows/WSL au §2.3). Famille d'instruments choisie : les pipeaux (README, PLAN, CLAUDE.md, agent `redacteur-docs` adaptés). `.gitignore` complété (secrets `.env.local`, `vendor/`, `var/`, uploads). Environnement vérifié : Docker 29.9.3 opérationnel, Compose v5.7.1, ports 8000/8080/8025/3306 libres. Aucun squelette Symfony, aucun `compose.yaml`, aucun test. Prochaine étape : fin de l'étape 0 (public cible, langues) puis étape 1 (stack Docker, agent `devops`) de `PLAN.md`.

## À faire

- [ ] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Famille d'instruments du catalogue : les **pipeaux** (choix de l'utilisateur, 2026-11-30). Les sous-types / catégories de pipeaux restent à décider (étape 4 de `PLAN.md`) — ne pas les inventer.
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).

## Points ouverts

- Public cible : **à définir** (`[VOTRE CHOIX]` dans le README) — ne pas inventer.
- Langues étrangères de la future traduction : **à définir**.

# Étape 2 — Squelette Symfony 7.4 LTS

- **Date** : 2026-11-30 16:24
- **Branche** : feature/03-symfony-skeleton

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, arbitrage du fichier généré `config/reference.php`, rédaction de la fiche, mise à jour de la mémoire et de `PLAN.md` |
| dev-symfony | sonnet | Génération du squelette `--webapp` dans le conteneur `php` (sous-dossier temporaire, puis déplacement à la racine), `.env`, fusion du `.gitignore` — OK |
| verificateur | haiku | Lints + PHPUnit OK ; ÉCHEC : `declare(strict_types=1);` absent des fichiers PHP du squelette |
| dev-symfony | sonnet | Ajout de `declare(strict_types=1);` dans les 9 fichiers PHP du projet — OK |
| verificateur | haiku | Lints + PHPUnit + page d'accueil OK ; ÉCHEC résiduel : `config/reference.php` régénéré sans `strict_types` par `cache:clear` |

**Échecs et reprises** : 1er passage de `verificateur` en ÉCHEC (convention `strict_types`), corrigé par `dev-symfony`. Au 2e passage, il ne restait que `config/reference.php`. Ce fichier est auto-généré par Symfony et réécrit à chaque `cache:clear`, donc un ajout manuel serait perdu. La session principale l'exclut de la règle (décision notée dans `MEMORY.md`). Sur les fichiers soumis à la règle, le verdict est donc OK.

## Fichier(s) modifié(s)

- `.gitignore` — modifié (ajout de `/config/secrets/prod/prod.decrypt.private.php` et `/assets/vendor/`)
- `.editorconfig` — créé
- `.env` — créé (`DATABASE_URL` MariaDB 11.4, `MAILER_DSN=smtp://mailer:1025`, mot de passe de dev identique à `compose.yaml`)
- `.env.dev` — créé (`APP_SECRET` de dev, convention Symfony)
- `.env.test` — créé
- `assets/app.js` — créé
- `assets/controllers.json` — créé
- `assets/controllers/csrf_protection_controller.js` — créé
- `assets/controllers/hello_controller.js` — créé
- `assets/stimulus_bootstrap.js` — créé
- `assets/styles/app.css` — créé
- `bin/console` — créé
- `bin/phpunit` — créé
- `composer.json` — créé
- `composer.lock` — créé
- `config/bundles.php` — créé
- `config/packages/asset_mapper.yaml` — créé
- `config/packages/cache.yaml` — créé
- `config/packages/csrf.yaml` — créé
- `config/packages/debug.yaml` — créé
- `config/packages/doctrine.yaml` — créé
- `config/packages/doctrine_migrations.yaml` — créé
- `config/packages/framework.yaml` — créé
- `config/packages/mailer.yaml` — créé
- `config/packages/messenger.yaml` — créé
- `config/packages/monolog.yaml` — créé
- `config/packages/notifier.yaml` — créé
- `config/packages/property_info.yaml` — créé
- `config/packages/routing.yaml` — créé
- `config/packages/security.yaml` — créé
- `config/packages/translation.yaml` — créé
- `config/packages/twig.yaml` — créé
- `config/packages/ux_turbo.yaml` — créé
- `config/packages/validator.yaml` — créé
- `config/packages/web_profiler.yaml` — créé
- `config/preload.php` — créé
- `config/reference.php` — créé (auto-généré)
- `config/routes.yaml` — créé
- `config/routes/framework.yaml` — créé
- `config/routes/security.yaml` — créé
- `config/routes/web_profiler.yaml` — créé
- `config/services.yaml` — créé
- `importmap.php` — créé
- `migrations/.gitignore` — créé
- `phpunit.dist.xml` — créé
- `public/index.php` — créé
- `src/Controller/.gitignore` — créé
- `src/Entity/.gitignore` — créé
- `src/Kernel.php` — créé
- `src/Repository/.gitignore` — créé
- `symfony.lock` — créé
- `templates/base.html.twig` — créé
- `tests/bootstrap.php` — créé
- `translations/.gitignore` — créé
- `PLAN.md` — modifié (étape 2 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Squelette Symfony **v7.4.25 (LTS)** `--webapp` généré dans le conteneur `php` (UID 1000), avec Doctrine ORM 3.8.0 et PHPUnit 13.4.8.
- Recipe Docker de Flex désactivé (`extra.symfony.docker: false`) : aucun `compose.yaml` parasite, notre stack reste intacte.
- `.env` configuré pour MariaDB 11.4 et Mailpit. Les variables injectées par `compose.yaml` priment. `.env.local` reste ignoré par git, et aucun n'a été créé.
- `declare(strict_types=1);` ajouté à tous les fichiers PHP du projet, sauf `config/reference.php` (fichier généré).
- `http://localhost:8000` affiche la page « Welcome to Symfony! ». Le code HTTP est 404, ce qui est normal en dev tant qu'aucune route d'accueil n'existe. La base répond (`SELECT VERSION()` → 11.4.14-MariaDB).

## Raison

Étape 2 de `PLAN.md` : base applicative nécessaire à l'installation des bundles (étape 3).

## Vérification

`verificateur` : `lint:container`, `lint:twig`, `lint:yaml` et `bin/phpunit` passent (exit 0, aucun test encore). La page d'accueil Symfony s'affiche. `vendor/`, `var/` et `.env.local` ne sont pas suivis par git. Verdict formel : ÉCHEC, causé uniquement par `config/reference.php`, que la session principale a exclu de la règle `strict_types` en tant que fichier généré. → **OK** sur le périmètre de la règle.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (squelette coché, revérification cochée), « Décisions » (exclusion des fichiers PHP générés de la règle `strict_types`).

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS webapp connecté à MariaDB et Mailpit
```

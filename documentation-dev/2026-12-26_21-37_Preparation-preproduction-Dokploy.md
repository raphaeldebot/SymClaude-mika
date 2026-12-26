# Préparation de la préproduction sur Dokploy

- **Date** : 2026-12-26 21:37
- **Branche** : topreproduct

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Conception, orchestration, relectures, mémoire et fiche |
| web-fetch | non relevé | Lecture de la documentation et du code de Dokploy |
| devops | sonnet | Images de production, compose, nginx, CI et guide ; pile testée en local |
| dev-symfony | sonnet | Commande `app:utilisateur:promouvoir-admin` et ses tests |
| auditeur-securite | opus | Audit : 0 critique, 1 haute, 6 moyennes, 15 basses |
| verificateur | haiku | Premier passage : OK (639 tests) |
| devops | sonnet | Corrections de l'audit, nouveaux essais |
| dev-symfony | sonnet | Plafonds de commande, limites par IP élargies, tests |
| verificateur | haiku | Passage final : OK (646 tests) |

**Échecs et reprises** : premier build de l'image en échec (purge apt), corrigé par `devops`. Limite nginx de 10 r/s proposée par l'audit trop stricte (156 recherches rejetées sur 300), portée à 30 r/s.

## Fichier(s) modifié(s)

Depuis le commit `f180e00` ; une partie a été commitée par l'utilisateur en cours de travail (`7f9092e` à `a77bc33`).

- `.claude/MEMORY.md` — modifié
- `.dockerignore` — créé
- `.github/dependabot.yml` — modifié
- `.github/workflows/ci.yml` — modifié
- `.gitignore` — modifié
- `config/packages/framework.yaml` — modifié
- `config/reference.php` — modifié
- `deploy/preprod/.env.example` — créé
- `deploy/preprod/compose.yaml` — créé
- `docker/nginx/prod.conf` — supprimé
- `docker/nginx/templates/default.conf.template` — créé
- `docker/nginx/templates/securite-entetes.inc.template` — créé
- `docker/prod/Dockerfile` — créé
- `docker/prod/entrypoint.sh` — créé
- `docker/prod/php-fpm.conf` — créé
- `docker/prod/php.ini` — créé
- `docs/architecture/decisions/0003-tunnel-de-commande.md` — modifié
- `docs/architecture/decisions/0007-refonte-ux-recherche-catalogue-live-back-office.md` — modifié
- `docs/architecture/overview.md` — modifié
- `docs/architecture/plan-refonte-ux-2026-12.md` — modifié
- `docs/architecture/propositions-evolution.md` — modifié
- `docs/devops/docker-setup.md` — modifié
- `docs/devops/github-actions.md` — modifié
- `docs/devops/performance-sylphea.md` — modifié
- `docs/devops/vps-preprod.md` — créé
- `src/Command/PromouvoirAdminCommand.php` — créé
- `src/Controller/CommandeController.php` — modifié
- `src/Exception/TropDArticlesException.php` — créé
- `src/Exception/TropDeCommandesException.php` — modifié
- `src/Service/CommandeService.php` — modifié
- `src/Service/InscriptionService.php` — modifié
- `templates/_partiels/plafond_commande.html.twig` — créé
- `templates/commande/index.html.twig` — modifié
- `templates/components/CartLive.html.twig` — modifié
- `tests/Command/PromouvoirAdminCommandTest.php` — créé
- `tests/Controller/CatalogueControllerTest.php` — modifié
- `tests/Controller/CommandeControllerTest.php` — modifié
- `tests/Controller/SecuriteControllerTest.php` — modifié
- `tests/Service/CommandeServiceTest.php` — modifié

## Résumé des changements

- Images `app` et `web` multi-étapes, compose Dokploy sans port public, migrations en tâche unique, emails capturés par Mailpit.
- Refus de démarrer si une variable obligatoire manque ; paiement factice activé pour la préproduction (choix de l'utilisateur).
- Commande de promotion du premier administrateur.
- Plafonds : 20 unités par commande, 10 commandes par jour et par compte, 100 par jour et par IP ; inscriptions 30/h (invalides 120/h) ; recherche 300/min.
- Guide pas à pas avec sécurisation du serveur, sauvegardes, retour arrière et liste de contrôle ; job CI de construction des images.

## Raison

Préparer la mise en préproduction sur un VPS Ubuntu avec Dokploy, site ouvert à tous, y compris pour des démonstrations en classe derrière une même IP.

## Vérification

`verificateur` : OK. 646 tests, 2194 assertions, 0 échec, 1 ignoré volontaire ; PHPStan, lints (dont conteneur en prod), schéma et audits de dépendances OK. Pile de préproduction testée en local : parcours d'achat complet, persistance, refus sans variable, secrets absents des images.

Non vérifié : Dokploy, Traefik, certificat, DNS, pare-feu, sauvegardes, rendu dans un navigateur, exécution du nouveau job CI sur GitHub. Non corrigés entièrement : interface Mailpit joignable depuis les autres conteneurs du serveur (définir `MAILPIT_UI_AUTH`), `var/cache` inscriptible.

## Mémoire

`.claude/MEMORY.md` mis à jour (point de reprise ajouté, limite d'inscriptions dans « Décisions »).

## Message de commit proposé

```
feat: préparer la préproduction Dokploy et plafonner les commandes
```

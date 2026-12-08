# Étape 12 — Qualité, sécurité et documentation

- **Date** : 2026-12-07 22:46
- **Branche** : feature/17-qualite

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | orchestration, redémarrage de la stack, cases de `PLAN.md`, `.gitignore`, fiche, mémoire |
| testeur | sonnet (Sonnet 5.5) | tests des parties critiques (voters, snapshots, `CommandeAdminService`, cas limites du panier) ; aucun bug trouvé |
| redacteur-docs | haiku (Haiku 5.5) | `docs/architecture/overview.md`, `docs/devops/docker-setup.md`, `database-schema.md`, `README.md` |
| auditeur-securite | opus (Opus 5.5) | audit complet : 0 critique, 3 hautes (1 nouvelle), 3 moyennes, 9 basses |
| architecte | opus (Opus 5.5) | mise à jour de l'ADR 0003 (redirection vers le paiement) |
| dev-symfony | sonnet (Sonnet 5.5) | correctifs : H1, M1 partielle, B1, B2, B3, B4, B6 et tests complémentaires |
| dev-symfony | sonnet (Sonnet 5.5) | PHPStan niveau 6 sur `src/` avec baseline |
| verificateur | haiku (Haiku 5.5) | lints, schéma, PHPStan, suite complète : OK, 296 tests, 869 assertions en 4 min 14 s |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/overview.md` — créé
- `docs/devops/docker-setup.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/decisions/0003-tunnel-de-commande.md` — modifié
- `README.md` — modifié
- `compose.yaml` — modifié (nginx lié à `127.0.0.1`)
- `docker/nginx/default.conf` — modifié (`server_tokens off`, `Permissions-Policy`, CSP complétée)
- `src/Entity/User.php` — modifié (`__serialize()`)
- `src/Dto/CatalogueQuery.php` — modifié
- `src/Dto/PaginationQuery.php` — modifié
- `config/packages/liip_imagine.yaml` — modifié (`data_root` restreint)
- `config/packages/framework.yaml` — modifié (limiteur `commande`)
- `src/Twig/ImageProduitExtension.php` — créé (filtre `miniature_produit`)
- `src/Twig/ImageSnapshotExtension.php` — modifié
- `src/Exception/TropDeCommandesException.php` — créé
- `src/Service/CommandeService.php` — modifié
- `src/Controller/CommandeController.php` — modifié
- `templates/admin/champ/lignes_commande.html.twig`, `templates/admin/champ/miniature.html.twig`, `templates/catalogue/detail.html.twig`, `templates/catalogue/liste.html.twig`, `templates/commande/index.html.twig`, `templates/components/CartLive.html.twig`, `templates/compte/commande.html.twig` — modifiés (`miniature_produit`)
- `src/Service/CartService.php`, `src/Service/Admin/CommandeAdminService.php`, `src/Controller/Admin/{User,Category,Product,Order}CrudController.php`, `src/Form/InscriptionType.php`, `src/Form/Admin/AjustementStockType.php`, `src/Form/Admin/ConfirmationType.php` — modifiés (annotations PHPStan)
- `composer.json`, `composer.lock`, `symfony.lock` — modifiés (PHPStan)
- `phpstan.dist.neon`, `phpstan-baseline.neon`, `tests/object-manager.php` — créés
- `tests/Security/CommandeVoterTest.php`, `tests/Security/JournalEtResilienceTest.php`, `tests/Service/Admin/CommandeAdminServiceIntegrationTest.php`, `tests/Service/SnapshotEtGardeIntegrationTest.php` — créés
- `tests/Service/CartServiceTest.php`, `tests/Controller/CatalogueControllerTest.php`, `tests/Controller/CompteCommandesControllerTest.php`, `tests/Controller/CommandeControllerTest.php` — modifiés
- `.gitignore` — modifié (`/.claude/settings.local.json`)
- `PLAN.md` — modifié (cases des étapes 9 et 12)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Tests : 296 au total (255 avant), dont voters, snapshots figés, services d'administration, bornes du panier, journal d'audit, `RetryableException`, produit supprimé dans « Mes commandes ».
- Audit : le code métier est sain. **H1** corrigé (nginx exposé sur tout le réseau, avec profiler et `APP_SECRET` accessibles) ; M1 partielle (`object-src`, `base-uri`, `frame-ancestors`) ; B1 (hash du mot de passe hors session), B2 (pagination bornée), B3 (en-têtes nginx), B4 (miniatures limitées à `public/uploads/products`), B6 (10 commandes par heure et par client).
- Documentation : architecture applicative avec diagrammes Mermaid, stack Docker, schéma, README, ADR 0003 à jour.
- Analyse statique : PHPStan 2.4 niveau 6 sur `src/`, baseline limitée au générateur d'illustrations de démo.
- Tout nouveau gabarit affichant une image produit doit utiliser `miniature_produit` (pas `imagine_filter`).

## Raison

Étape 12 de `PLAN.md` : qualité, sécurité et documentation avant la CI et la préproduction.

## Vérification

`verificateur` : OK (lint:container, lint:twig, lint:yaml, schema:validate, PHPStan sans erreur, 296 tests, 869 assertions en 4 min 14 s, worker sain, miniature servie, pages en 200).

## Mémoire

`.claude/MEMORY.md` mis à jour (point de reprise, décisions, points ouverts de sécurité pour la préproduction).

## Message de commit proposé

```
feat: étape 12, tests complémentaires, durcissement sécurité, documentation d'architecture et PHPStan
```

# Étape 4 — Implémentation du modèle de données, migration et environnement de test

- **Date** : 2026-12-02 10:14
- **Branche** : feature/06-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, migration de la base de test, correctif d'un test, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | Enum, entités, repositories, listener de slug, configuration (workflow, Vich, traduction, sécurité), 19 tests — terminé |
| migrations | sonnet | Migration unique générée, relue et appliquée en dev ; `schema:validate` OK — terminé |
| devops | sonnet | `APP_ENV` retiré de l'environnement du conteneur `php` ; droits MariaDB sur les bases `_test` — terminé |
| verificateur | haiku | Vérification complète — KO (un `->setStatus(` dans un test) |
| verificateur | haiku | Revérification après correctif — OK |

**Échecs et reprises** :
- `dev-symfony` a signalé deux problèmes d'environnement : tests `KernelTestCase` lancés en dev à cause de `APP_ENV=dev` imposé par le conteneur, et utilisateur MariaDB sans droits sur `app_test`. Confiés à `devops` (en parallèle de `migrations`).
- `devops` : un premier `GRANT` mal échappé a été corrigé ; les lignes de `mysql.db` de `app` contenant « test » ont été supprimées avant de refaire le `GRANT`. Le script d'initialisation n'a pas pu être testé sur un volume neuf.
- `verificateur` (premier passage) : KO à cause de `$commande->setStatus(...)` dans `tests/Entity/OrderTest.php`. Correctif par la session principale : test déplacé dans `OrderProcessWorkflowTest`, qui passe par la transition `checkout`. Second passage OK.
- `database-schema.md` ne contenait pas le plan d'implémentation numéroté ni la liste de tests annoncés par `architecte` : `dev-symfony` les a déduits des ADR.

## Fichier(s) modifié(s)

- `src/Enum/OrderStatus.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `src/EventListener/CategorySlugListener.php` — créé
- `translations/messages.fr.yaml` — créé
- `config/packages/workflow.yaml` — modifié
- `config/packages/vich_uploader.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `migrations/Version20261202091239.php` — créé
- `compose.yaml` — modifié
- `docker/database/initdb.d/01-grant-test-databases.sh` — créé
- `tests/Entity/OrderTest.php` — créé
- `tests/Entity/CategoryTest.php` — créé
- `tests/Entity/ValidationTest.php` — créé
- `tests/Enum/OrderStatusTest.php` — créé
- `tests/Workflow/OrderProcessWorkflowTest.php` — créé
- `tests/Architecture/NoDirectSetStatusTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-14_Etape-4-implementation-modele-donnees.md` — créé

## Résumé des changements

- Modèle implémenté selon `docs/architecture/database-schema.md` : UUIDv7 générés dans le constructeur, montants en `int` (centimes), `Order` sur la table `customer_order`, `OrderItem` en snapshot `readonly`, `Order::addItem()` et `setStatus()` réservé au marking store.
- Workflow `order_process` : 6 places issues de l'enum, transitions `checkout`, `pay`, `ship`, `cancel`, `refund`.
- Vich : plus de suppression des anciennes images ; `default_locale: fr` ; provider de sécurité sur l'entité `User` (`email`).
- Migration unique (BINARY(16), INT UNSIGNED, clés étrangères RESTRICT / CASCADE / SET NULL, index uniques), appliquée en dev et en test. Elle crée aussi `messenger_messages` (transport Doctrine de Messenger, livré avec le squelette).
- Docker : `APP_ENV` n'est plus forcé dans le conteneur `php` ; droits de `app` sur `app\_test%` (appliqués à la base existante et prévus par un script d'initialisation).

## Raison

Étape 4 de `PLAN.md` : implémenter le modèle conçu par `architecte` (ADR 0001 et 0002) et rendre la commande de test de référence (`docker compose exec php php bin/phpunit`) opérationnelle.

## Vérification

Verdict de `verificateur` : **OK** (second passage) — `lint:container`, `lint:twig`, `lint:yaml config/ translations/`, `workflow:dump order_process` (6 places, 7 flèches), `doctrine:schema:validate` en dev et en test, `doctrine:migrations:status` à jour, `bin/phpunit` sans `-e` : 19 tests, 40 assertions ; `strict_types` partout, aucun float, aucun `->setStatus(` hors `Order`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise ». `PLAN.md` : étape 4 cochée.

## Message de commit proposé

```
feat: modèle de données (Category, Product, User, Order, OrderItem), workflow order_process et migration initiale
```

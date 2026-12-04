# Étape 9 : tunnel de commande (adresse belge, création atomique, historique)

- **Date** : 2026-12-04 11:45
- **Branche** : feature/13-commande

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | orchestration, questions à l'utilisateur (pays livré : Belgique seule), rédaction de la fiche |
| architecte | opus (Opus 5.5) | conception : ADR 0003, mise à jour de `database-schema.md`, plan en 11 tâches |
| dev-symfony | sonnet | implémentation T1 à T11 (Embeddable `PostalAddress`, `CommandeService`, contrôleurs, voter, templates, migration), ajustements Belgique |
| testeur | sonnet | 59 nouveaux tests (adresse, DTO, garde, service atomique, contrôleurs, historique) ; suite verte (127 tests) |
| dev-symfony | sonnet | deux corrections : contrainte `Length(64)` sur l'empreinte du panier, code `commande_vide` sur la garde |
| verificateur | haiku | lints, `schema:validate`, suite complète : OK (129 tests, 446 assertions) |

**Échecs et reprises** : migration d'abord en erreur de syntaxe (apostrophe dans la description), corrigée par `dev-symfony` ; `testeur` a dû réactiver `catchExceptions` sur le client de test après `createLiveComponent()`. Aucun renvoi à un autre agent.

## Fichier(s) modifié(s)

- `.claude/MEMORY.md` — modifié
- `assets/styles/composants.css` — modifié
- `config/packages/csrf.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/services.yaml` — modifié
- `docs/architecture/database-schema.md` — modifié
- `docs/architecture/decisions/0003-tunnel-de-commande.md` — créé
- `migrations/Version20261204092448.php` — créé
- `src/Controller/CommandeController.php` — créé
- `src/Controller/CompteController.php` — modifié
- `src/Dto/PaginationQuery.php` — créé
- `src/Dto/RecapitulatifPanier.php` — créé
- `src/Dto/ValidationCommande.php` — créé
- `src/Entity/Order.php` — modifié
- `src/Entity/PostalAddress.php` — créé
- `src/Enum/PaysLivraison.php` — créé
- `src/EventListener/CommandeInvalideListener.php` — créé
- `src/EventListener/Workflow/CheckoutGuardListener.php` — créé
- `src/Exception/PanierModifieException.php` — créé
- `src/Exception/PanierVideException.php` — créé
- `src/Factory/OrderFactory.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Security/Voter/CommandeVoter.php` — créé
- `src/Service/CommandeService.php` — créé
- `src/Twig/ImageSnapshotExtension.php` — créé
- `src/Twig/PaysExtension.php` — créé
- `templates/commande/index.html.twig` — créé
- `templates/components/CartLive.html.twig` — modifié
- `templates/compte/_commandes.html.twig` — créé
- `templates/compte/commande.html.twig` — créé
- `templates/compte/commandes.html.twig` — créé
- `templates/compte/index.html.twig` — modifié
- `tests/Controller/CommandeControllerTest.php` — créé
- `tests/Controller/CompteCommandesControllerTest.php` — créé
- `tests/Dto/ValidationCommandeTest.php` — créé
- `tests/Entity/OrderTest.php` — modifié
- `tests/Entity/PostalAddressTest.php` — créé
- `tests/Enum/PaysLivraisonTest.php` — créé
- `tests/Service/CommandeServiceTest.php` — créé
- `tests/Workflow/OrderProcessWorkflowTest.php` — modifié

## Résumé des changements

- Adresse de livraison copiée dans `Order` (Embeddable `PostalAddress`, colonnes `shipping_*`, obligatoire dans le constructeur) ; pays livré : **Belgique seule**, code postal à 4 chiffres, extensible sans migration.
- Page unique `/commande` (récapitulatif + formulaire), réservée aux clients connectés, CSRF sans état, erreurs du DTO réaffichées en 422.
- Création atomique : `wrapInTransaction()` avec snapshot des lignes et transition `checkout` avant le flush ; panier vidé après le commit ; empreinte du panier (409 si changement) ; garde « commande non vide ».
- Historique « Mes commandes » paginé et détail d'une commande, `CommandeVoter` (404 pour la commande d'autrui) ; lien « Passer la commande » dans le panier.
- Redirection 303 vers `/compte/commandes/{id}` : cible à remplacer par le paiement à l'étape 10.

## Raison

Étape 9 de `PLAN.md` : transformer le panier en commande de façon atomique, sans modifier le statut hors workflow.

## Vérification

verificateur : OK (lint:container, lint:twig, lint:yaml, doctrine:schema:validate, workflow:dump ; PHPUnit 129 tests, 446 assertions).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, décisions (tunnel de commande, livraison en Belgique).

## Message de commit proposé

```
feat: tunnel de commande (adresse de livraison belge, création atomique, historique des commandes)
```

# Étape 8 — Panier (Symfony UX Live Components)

- **Date** : 2026-12-02 11:47
- **Branche** : feature/11-panier

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Règles métier du panier (accès anonyme, plafonds, purge), orchestration (sans `architecte` : spécification de CLAUDE.md §4.2 suffisante), contrôle de l'enregistrement des composants, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | `CartService`, DTO, enum de résultat, 3 composants Live, page `/panier`, CSS, 16 tests — terminé |
| verificateur | haiku | Lints (dev et prod), PHPUnit, routes, HTTP, contrôles statiques — OK |

**Échecs et reprises** :
- `testeur` non sollicité : les tests unitaires du `CartService` prévus par `PLAN.md` ont été écrits par `dev-symfony` avec les composants.
- `verificateur` n'a pas pu lire la liste complète de `debug:twig-component` (sortie tronquée) : la session principale a confirmé que `AddToCartButton`, `CartCounter` et `CartLive` sont enregistrés comme composants Live.
- Observation de `verificateur` sur `CatalogueController` (appels à `ProductRepository`) : jugée conforme à CLAUDE.md §5 (délégation à un repository, aucune requête construite dans le contrôleur).

## Fichier(s) modifié(s)

- `src/Service/CartService.php` — créé
- `src/Dto/LigneDePanier.php` — créé
- `src/Enum/ResultatAjoutPanier.php` — créé
- `src/Twig/Components/AddToCartButtonComponent.php` — créé
- `src/Twig/Components/CartCounterComponent.php` — créé
- `src/Twig/Components/CartLiveComponent.php` — créé
- `src/Controller/PanierController.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `templates/components/AddToCartButton.html.twig` — créé
- `templates/components/CartCounter.html.twig` — créé
- `templates/components/CartLive.html.twig` — créé
- `templates/panier/index.html.twig` — créé
- `templates/base.html.twig` — modifié
- `templates/catalogue/detail.html.twig` — modifié
- `templates/catalogue/liste.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `tests/Service/CartServiceTest.php` — créé
- `tests/Twig/Components/PanierComponentsTest.php` — créé
- `tests/Controller/PanierControllerTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_11-47_Etape-8-panier-live.md` — créé

## Résumé des changements

- `CartService` : session via `RequestStack::getSession()`, clé `panier`, uniquement `[uuid RFC 4122 => int]` ; API `ajouter()` (renvoie `ResultatAjoutPanier`), `modifierQuantite()`, `retirer()`, `vider()`, `lignes()`, `avertissements()`, `nombreArticles()`, `sousTotalEnCentimes()` ; plafond par ligne `min(stock, 10)` ; purge des produits inactifs ou supprimés et ajustement au stock, avec avertissements ; totaux recalculés depuis la base en centimes ; une requête (`trouverActifsParIds()`).
- Composants Live : `AddToCartButton` (fiche avec quantité, version compacte sur les cartes, désactivé en rupture), `CartCounter` (badge de l'en-tête, `#[LiveListener('panier:modifie')]`), `CartLive` (quantités +/−, retrait, vidage, sous-total, panier vide).
- Page `/panier` (`app_panier`), accessible sans connexion ; « Passer la commande » désactivé en attendant l'étape 9.
- Cartes du catalogue restructurées (`<div class="carte">` + lien interne) : un bouton ne peut pas se trouver dans un lien.
- Aucun JavaScript maison, aucun `fetch()` ; aucune protection CSRF désactivée (Live 3.8 exige des en-têtes non « CORS-safelisted »).

## Raison

Étape 8 de `PLAN.md`, selon CLAUDE.md §4.2.

## Vérification

Verdict de `verificateur` : **OK** — `lint:container` (dev et prod), `lint:twig` (10 fichiers), `lint:yaml` (35 fichiers), `bin/phpunit` : 64 tests, 216 assertions ; routes `app_panier` et `ux_live_component` ; `/panier`, `/catalogue`, `/produit/<uuid>` → 200 avec `data-controller="live"` ; en-têtes de sécurité présents ; contrôles statiques conformes. Clics réels dans un navigateur non testés par les agents (à confirmer par l'utilisateur).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise ».

## Message de commit proposé

```
feat: panier Live Components (CartService, AddToCartButton, CartCounter, CartLive, page /panier) avec tests
```

# Étape 6 — Catalogue public

- **Date** : 2026-12-02 10:29
- **Branche** : feature/08-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, nom de boutique provisoire, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | Layout, CSS, contrôleur, DTO, repository, extension Twig de prix, filtre Liip, templates, tests — terminé |
| verificateur | haiku | Lints, PHPUnit, routes, HTTP, contrôles statiques — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/CatalogueController.php` — créé
- `src/Dto/CatalogueQuery.php` — créé
- `src/Twig/PrixExtension.php` — créé
- `templates/catalogue/liste.html.twig` — créé
- `templates/catalogue/detail.html.twig` — créé
- `tests/Controller/CatalogueControllerTest.php` — créé
- `tests/Twig/PrixExtensionTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-29_Etape-6-catalogue-public.md` — créé

## Résumé des changements

- Routes : `/` (redirection vers le catalogue), `/catalogue` (9 produits actifs par page, du plus récent au plus ancien), `/catalogue/categorie/{slug}`, `/produit/{id}` (UUID ; 404 pour un produit inactif, inconnu ou un UUID invalide).
- Pagination par `#[MapQueryString]` sur le DTO `readonly` `CatalogueQuery` (`page` positive, `?page=0` → 404) ; requêtes dans `ProductRepository` (QueryBuilder + Paginator).
- Filtre Twig `|prix` : centimes → « 1 499,00 € » avec `intdiv` et modulo, sans float.
- Miniatures `product_thumb` et nouveau filtre `product_large` (800 px), repli « Pas d'image ».
- Layout `lang="fr"`, nom de boutique provisoire « La Boutique des Pipeaux », CSS maison responsive sans CDN ; blocs vides réservés au panier et au compte (étapes 7-8).

## Raison

Étape 6 de `PLAN.md` : premier rendu public du catalogue.

## Vérification

Verdict de `verificateur` : **OK** — `lint:container`, `lint:twig` (3 fichiers), `lint:yaml` (33 fichiers), `bin/phpunit` : 35 tests, 115 assertions ; routes présentes ; `/catalogue` → 200, `/produit/pas-un-uuid` → 404 ; `strict_types` partout, aucun float, aucune requête Doctrine dans les contrôleurs, aucun `fetch(` dans le code du projet.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Points ouverts » (nom de la boutique, `CategoryFactory`).

## Message de commit proposé

```
feat: catalogue public (liste paginée, filtre par catégorie, détail produit, filtre prix) avec tests
```

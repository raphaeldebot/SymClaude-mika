# Illustrations de démo sobres (v4) et doublon « Rupture de stock »

- **Date** : 2026-12-08 14:53
- **Branche** : feature/refonte-sylphea

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | cadrage, contrôle visuel de 3 images, fiche |
| dev-symfony | sonnet (Sonnet 5.5) | suppression du doublon, réécriture du générateur d'illustrations (v4), tests, ADR |
| verificateur | haiku (Haiku 5.5) | OK : 392 tests, 1175 assertions en 5 min 19 s, PHPStan sans erreur |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Factory/IllustrationInstrumentGenerator.php` — réécrit (rendu v4)
- `templates/catalogue/_carte_produit.html.twig`, `templates/catalogue/detail.html.twig` — modifiés (libellé en double retiré)
- `tests/Controller/CatalogueControllerTest.php`, `tests/Factory/IllustrationInstrumentGeneratorTest.php` — modifiés
- `docs/architecture/decisions/0006-identite-visuelle-sylphea.md` — modifié (révision des illustrations)
- `public/uploads/products/*.webp` (non versionné) — 18 images v4 régénérées

## Résumé des changements

- Doublon : « Rupture de stock » était affiché par la carte et par le composant `AddToCartButton`. Seul le composant le garde (aussi corrigé sur la fiche produit). Deux tests le verrouillent.
- Illustrations : suppression des cercles, ensō, lune, branches, brume et liserés. Fond vert profond en dégradé avec vignettage, éclairage de studio, reflets selon la matière, veinage du bois, ombre portée et ombre de contact, grain fin, cadrage commun. Nom de fichier `v4`.
- Limite assumée : GD ne produit pas de photo ; le rendu est un packshot illustré soigné. De vraies photos peuvent remplacer ces images sans changer le code.

## Raison

Retour de l'utilisateur sur la refonte Sylphéa : rendu plus sobre et premium, doublon d'état de stock.

## Vérification

`verificateur` : OK (lints, schéma, PHPStan, 392 tests, pages en 200, miniature `image/webp`, au plus une mention de rupture par carte). Point relevé, antérieur à la refonte et non traité : les 9 boutons `AddToCartButton` d'une page partagent le même `id` DOM.

## Mémoire

Sans objet (aucune décision nouvelle).

## Message de commit proposé

```
fix: illustrations de démo sobres (studio, bois, sans éléments décoratifs) et doublon « Rupture de stock »
```

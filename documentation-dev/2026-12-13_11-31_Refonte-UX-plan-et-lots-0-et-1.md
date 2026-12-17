# Refonte UX/UI — audit, plan (ADR 0007) et lots 0 et 1

- **Date** : 2026-12-13 11:31
- **Branche** : feature/refonte-ux

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | orchestration, vérification du conteneur après redémarrage, diagnostic des 2 échecs de test, rédaction de la fiche |
| verificateur | haiku (Haiku 5.5) | vérification complète avant la mission : OK (634 tests) |
| architecte | opus (Opus 5.5) | audit réel du code, plan en 17 lots + 2b, ADR 0007 : OK |
| devops | sonnet (Sonnet 5.5) | lot 0, mesure de performance « avant » : OK |
| dev-symfony | sonnet (Sonnet 5.5) | lot 1, service de lecture du catalogue : OK après correction d'un test |
| verificateur | haiku (Haiku 5.5) | vérification du lot 1 : ÉCHEC (2 tests), cause = cache de test périmé |

**Échecs et reprises** : `verificateur` a signalé 2 échecs dans `PagesErreurTest` (500 au lieu de 404, injection de `CatalogueController`). Le code était correct : le conteneur du cache de test avait été compilé avant le lot 1. Après `cache:clear --env=test`, les 4 tests passent et les 422 tests de `tests/Controller`, `tests/Dto`, `tests/Repository` et `tests/Service/Catalogue` sont verts (1 ignoré). Aucun agent relancé.

## Fichier(s) modifié(s)

- `docs/architecture/plan-refonte-ux-2026-12.md` — créé
- `docs/architecture/decisions/0007-refonte-ux-recherche-catalogue-live-back-office.md` — créé
- `docs/devops/mesures-perf/avant-refonte-ux.md` — créé
- `src/Dto/CritereCatalogue.php` — créé
- `src/Dto/PageCatalogue.php` — créé
- `src/Service/Catalogue/LectureCatalogue.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Controller/CatalogueController.php` — modifié
- `tests/Dto/CritereCatalogueTest.php` — créé
- `tests/Service/Catalogue/LectureCatalogueTest.php` — créé
- `tests/Repository/ProductRepositoryRechercheTest.php` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Audit du code réel et plan de refonte par lots ; aucune migration nécessaire ; l'ADR 0007 est **proposé**.
- Lot 0 : mesure « avant » (debug actif, bind mount 9p) : TTFB médian de 1,4 à 1,6 s par page à chaud, quelle que soit la page.
- Lot 1 : `CritereCatalogue` (readonly, prix en centimes entiers lus depuis une chaîne), `PageCatalogue`, `LectureCatalogue` (`paginer`, `bornesPrix`) ; `ProductRepository::paginerActifs(CritereCatalogue, int)` et `bornesPrix()` ; le contrôleur délègue. Aucun changement de comportement ni de rendu.

## Raison

Préparer les Live Components de la recherche prédictive (lot 2) et du catalogue dynamique (lot 3) sur une seule porte d'entrée de lecture, et poser une référence de performance.

## Vérification

`verificateur` : lints, PHPStan (90 fichiers) et schéma OK ; suite complète 647 tests avec 2 échecs dus au cache de test périmé. Après `cache:clear --env=test`, relance ciblée de 422 tests (contrôleurs, DTO, dépôts, service catalogue) : OK. La suite complète n'a pas été relancée entièrement après le nettoyage du cache.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » ajouté ; ligne de décision de `architecte` conservée.

## Message de commit proposé

```
refactor: service de lecture du catalogue (lot 1) et mesure de performance avant refonte UX
```

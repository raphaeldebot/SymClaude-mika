# Refonte UX/UI — lots 2 et 3 : recherche prédictive et catalogue dynamique

- **Date** : 2026-12-13 12:39
- **Branche** : feature/refonte-ux

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | orchestration, lecture des rapports, rédaction de la fiche et du point de reprise |
| dev-symfony | sonnet (Sonnet 5.5) | lot 2 : recherche prédictive (composant Live `RechercheEntete`, combobox) : OK |
| verificateur | haiku (Haiku 5.5) | lot 2 : OK (676 tests) |
| dev-symfony | sonnet (Sonnet 5.5) | lot 3 : catalogue en Live Component `CatalogueProduits` : OK |
| verificateur | haiku (Haiku 5.5) | lot 3 : OK (721 tests) |

**Échecs et reprises** : aucun. Le piège du cache de test périmé (fiche précédente) a été évité en lançant `cache:clear --env=test` avant chaque vérification.

## Fichier(s) modifié(s)

Lot 2 :
- `src/Dto/Suggestions.php` — créé
- `src/Twig/Components/RechercheEnteteComponent.php` — créé
- `templates/components/RechercheEntete.html.twig` — créé
- `assets/controllers/recherche_controller.js` — créé
- `assets/lib/attente_requetes_live.js` — modifié
- `assets/styles/composants.css` — modifié
- `templates/base.html.twig` — modifié
- `config/packages/framework.yaml` — modifié
- `src/Service/Catalogue/LectureCatalogue.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/CategoryRepository.php` — modifié
- `tests/Twig/Components/RechercheEnteteTest.php` — créé
- `tests/Repository/RechercheEnteteRepositoryTest.php` — créé
- `tests/Architecture/CollationRechercheTest.php` — créé
- `tests/Architecture/AucunFetchManuelTest.php` — créé
- `tests/Controller/RechercheEnteteGabaritTest.php` — créé
- `tests/Service/Catalogue/LectureCatalogueSuggestionsTest.php` — créé

Lot 3 :
- `src/Twig/Components/CatalogueProduitsComponent.php` — créé
- `templates/components/CatalogueProduits.html.twig` — créé
- `src/EventSubscriber/UrlCatalogueLiveSubscriber.php` — créé
- `assets/controllers/depliant_controller.js` — créé
- `templates/catalogue/liste.html.twig` — modifié
- `templates/catalogue/_filtres.html.twig` — supprimé
- `src/Controller/CatalogueController.php` — modifié
- `assets/styles/pages.css` — modifié
- `tests/Twig/Components/CatalogueProduitsTest.php` — créé
- `tests/Controller/CatalogueLiveTest.php` — créé
- `tests/Controller/CatalogueTriFiltreTest.php` — modifié
- `tests/Controller/CataloguePrixTest.php` — modifié
- `tests/Controller/RechercheCatalogueTest.php` — modifié

## Résumé des changements

- Recherche prédictive dans l'en-tête : suggestions dès 2 caractères (6 produits et 3 collections au plus), débounce 300 ms, combobox WAI-ARIA, limiteur `suggestions` (120/min/IP), repli sans JavaScript par le formulaire GET, produits inactifs jamais exposés.
- Catalogue dynamique (`/catalogue`, Ocarina, Pipeau) : tri, stock, prix et recherche appliqués sans bouton, URL conservée en `replaceState`, compteur annoncé, puces de filtres supprimables, réinitialisation, état vide utile, panneau de filtres mobile, bornes de prix réelles à la place du « 100000 », repli sans JavaScript (bouton « Appliquer » dans `<noscript>`).
- Écart connu : le `h1` et le `<title>` ne suivent pas une recherche saisie dans le champ du catalogue (le compteur et les puces, eux, sont exacts).

## Raison

Lots 2 et 3 du plan `docs/architecture/plan-refonte-ux-2026-12.md` (ADR 0007), pour supprimer la friction de la recherche et des filtres.

## Vérification

`verificateur` : lints (44 gabarits Twig, 33 YAML), PHPStan (94 fichiers), schéma Doctrine OK ; suite complète 721 tests, 2669 assertions, 1 ignoré, 14 min 11 s. Le rendu navigateur, le clavier, le panneau mobile et la navigation « Précédent » ne sont pas vérifiés automatiquement ; l'utilisateur a validé la recherche dans son navigateur, le catalogue reste à essayer. Note : `templates/emails/confirmation_commande.html.twig` contient des attributs `style=` (inhérents aux e-mails HTML, fichier non modifié).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » ajouté.

## Message de commit proposé

```
feat: recherche prédictive et catalogue à filtres dynamiques (lots 2 et 3, ADR 0007)
```

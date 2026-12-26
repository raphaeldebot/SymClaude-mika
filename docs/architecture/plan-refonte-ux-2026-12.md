# Plan de refonte UX/UI et ergonomie — Sylphéa (décembre 2026)

- **Date :** 2026-12-13
- **Auteur :** agent `architecte`
- **Statut :** plan proposé ; **rien n'est implémenté**. Les décisions structurantes sont consignées dans l'[ADR 0007](decisions/0007-refonte-ux-recherche-catalogue-live-back-office.md).
- **Références :** [ADR 0005](decisions/0005-back-office-easyadmin.md), [ADR 0006](decisions/0006-identite-visuelle-sylphea.md), [propositions d'évolution](propositions-evolution.md), [rapport de performance](../devops/performance-sylphea.md).
- **Préalable :** l'arbre de travail contient environ 88 fichiers modifiés non commités (branche `feature/refonte-sylphea`). Il faut les committer et fusionner avant le lot 1, puis ouvrir une branche dédiée (par exemple `feature/19-refonte-ux`) : sans cela, les fiches de `documentation-dev/` et les diffs de chaque lot seraient illisibles.

Estimations relatives : **S** = un ou deux fichiers et leurs tests ; **M** = plusieurs couches (service, composant, gabarit, CSS, tests) ; **L** = plusieurs jours de travail ou une décision préalable.

---

## 1. Audit du code existant (vérifié le 2026-12-13)

Lecture du code, du `vendor/` du conteneur `php` et de la base de dev **en lecture seule** (requêtes `SELECT` uniquement ; aucune donnée modifiée, aucune fixture rechargée).

### 1.1 Recherche (priorité 1)

| Élément | État | Où |
| --- | --- | --- |
| Formulaire de recherche `GET` dans l'en-tête, utilisable sans JavaScript | **existe** | `templates/base.html.twig` l. 50-57 ; testé par `NavigationEtPiedTest::testRechercheDeLEnTeteFonctionneSansJavaScript` |
| Recherche par mots (`LIKE`, jokers échappés, 6 mots au plus, paramètres liés) | **existe** | `src/Repository/ProductRepository.php` l. 232-244 |
| Insensibilité aux accents et à la casse | **existe de fait** : collation `utf8mb4_uca1400_ai_ci` sur `product.name`, `product.description` et `category.name` (`LIKE '%ceramique%'` trouve « céramique », vérifié). La collation vient du serveur MariaDB 11.4, non d'une migration. | `information_schema.COLUMNS` |
| Limiteur `recherche` (300/min/IP depuis le 2026-12-26) | **existe** ; le 429 est en **texte brut** | `src/Controller/CatalogueController.php` l. 70-88 |
| Suggestions, combobox, Live Component, croix d'effacement, navigation au clavier, suggestions de catégories, états de chargement et vide, tolérance aux fautes | **manque** | — |
| Index plein texte | absent (index de `product` : `PRIMARY`, `(is_active, created_at)`, `category_id`) | base |

### 1.2 Catalogue (priorité 2)

| Élément | État | Où |
| --- | --- | --- |
| DTO `CatalogueQuery` (`q`, `page`, `tri`, `enStock`, `prixMin`, `prixMax`), conversion en centimes sans `float`, 404 sur valeur invalide | **existe** | `src/Dto/CatalogueQuery.php` |
| Formulaire de filtres `GET` avec bouton « Appliquer » | **existe** (à remplacer) | `templates/catalogue/_filtres.html.twig` l. 3-35 (bouton l. 31) |
| « Réinitialiser les filtres » | **existe** (un lien) | `_filtres.html.twig` l. 32-34 ; `liste.html.twig` l. 98 |
| Compteur de résultats (singulier/pluriel, prix en clair) | **existe**, rendu serveur, non annoncé | `templates/catalogue/liste.html.twig` l. 18-33 |
| Pagination qui conserve les filtres, fenêtre de pages | **existe** | `liste.html.twig` l. 71-92 ; `src/Service/FenetrePagination.php` |
| État vide utile (texte et deux actions) | **existe** | `liste.html.twig` l. 93-101 |
| Barre des collections (liens, `aria-current`) | **existe** | `liste.html.twig` l. 54-60 |
| « 100 000 € » par défaut sur le prix maximum | **c'est un texte indicatif** (`placeholder="100000"`), pas une valeur appliquée ; « 0 » pour le minimum | `_filtres.html.twig` l. 23 et l. 18 |
| Bornes calculées sur les produits actifs | **manque** (données actuelles : de 600 à 34 900 centimes, 17 produits actifs sur 18) | — |
| Live Component, application sans bouton, synchronisation de l'URL, filtres actifs supprimables un à un, état de chargement, panneau mobile | **manque** | — |
| Live Component 3.8.1 : `url: true` met l'URL à jour par `replaceState` **seulement** ; `UrlMapping(as, mapPath)` | constat | `vendor/symfony/ux-live-component/assets/dist/live_controller.js` l. 1752 ; `src/Metadata/UrlMapping.php` |

### 1.3 Navigation (priorité 3)

| Élément | État | Où |
| --- | --- | --- |
| Entrée « Administration » affichée seulement avec `ROLE_ADMIN` | **existe** | `base.html.twig` l. 70-72 ; tests `NavigationEtPiedTest` l. 102 et `AccesAdminTest` l. 159 |
| Contrôle serveur de `/admin` | **existe** : `access_control` `^/admin` = `ROLE_ADMIN` **et** `IS_AUTHENTICATED_FULLY` (`config/packages/security.yaml` l. 51), plus `#[IsGranted('ROLE_ADMIN')]` sur le tableau de bord et chaque contrôleur CRUD ; anonyme redirigé, client 403 (`AccesAdminTest`) | — |
| Retour à la boutique depuis `/admin` | **existe** (vers `app_catalogue`) | `src/Controller/Admin/DashboardController.php` l. 83 |
| Menu utilisateur regroupé | **manque** : salutation, Administration, Mon compte, Mes commandes et Déconnexion sont des liens à plat | `base.html.twig` l. 67-84 |
| Compteur du panier | **existe** (`CartCounter`, Live, `aria-current` mémorisé) | `base.html.twig` l. 88 |
| États actifs (`aria-current="page"`, macro unique) | **existe** | `templates/_partiels/_liens.html.twig` |
| En-tête collant | **existe** | `assets/styles/base.css` l. 129 |
| Menu mobile compact (Échap, focus, `turbo:before-cache`) | **existe** | `assets/controllers/menu_controller.js` |
| Guide dans l'en-tête | **manque** (pied de page seulement) | `base.html.twig` l. 132 |
| Bouton audio | `aria-pressed` et icônes, **sans libellé visible** de l'état | `base.html.twig` l. 89-94 |
| Remarque | Un administrateur connecté par « Rester connecté » voit « Administration », mais `/admin` exige une connexion complète : il est redirigé vers `/connexion`. Comportement voulu (audit), à rendre explicite dans le menu. | — |

### 1.4 Front-office (priorité 4)

| Élément | État | Où |
| --- | --- | --- |
| Héros, collections, Nouveautés, « L'art du souffle », mention de démonstration | **existent** | `templates/accueil/index.html.twig` l. 7-24, 26-59, 61-71, 73-91 (mention l. 90) |
| Nouveautés sans ligne orpheline | **manque** : 4 produits (`CatalogueController::NOUVEAUTES_ACCUEIL`) dans une grille à 3 colonnes (`composants.css` l. 75-76), soit 3 + 1. Même défaut pour les 4 suggestions de la fiche. | — |
| « L'art du souffle » mettant en valeur l'instrument jouable | **manque** : un paragraphe seulement (l. 85-88) | — |
| Carte produit réutilisable | **partiel Twig inclus**, pas un composant | `templates/catalogue/_carte_produit.html.twig` |
| Aucun lien ni bouton imbriqué | **respecté** (le bouton est hors du lien) | `_carte_produit.html.twig` l. 8-34 |
| Stock avant le bouton | **partiel** : « En stock / Plus que N » est avant, mais « Rupture de stock » est rendu **après** le bouton « Indisponible » | `templates/components/AddToCartButton.html.twig` l. 5-7 |
| Titres non tronqués | **manque** : `line-clamp: 2` | `assets/styles/composants.css` l. 105-109 |
| Retour visuel à l'ajout | **existe** (message dans la zone `aria-live`, animation du badge) | `AddToCartButton.html.twig` l. 19-24 |
| Illustrations GD | version `v4` « packshot » (744 lignes) | `src/Factory/IllustrationInstrumentGenerator.php` l. 88 |
| Bannières Catalogue, Ocarina et Pipeau | **manque** : bandeau textuel avec volute (`liste.html.twig` l. 35-44) ; aucune image de collection en base (ADR 0006) | — |
| Instrument jouable (8 touches, souris, tactile, relâchement sur `blur` et `visibilitychange`, garde des champs de saisie, mention « Simulation sonore ») | **existe** | `templates/catalogue/_instrument.html.twig` ; `assets/controllers/instrument_controller.js` l. 183-192 |
| Connexion : libellés, `autocomplete` | **existe** ; **manque** : afficher/masquer le mot de passe | `templates/securite/connexion.html.twig` |
| Inscription : afficher/masquer, robustesse, erreurs en français, pas de « mot de passe oublié » factice | **existe** | `templates/securite/inscription.html.twig`, `assets/controllers/mot-de-passe_controller.js` |
| Panier, commande, paiement factice (succès, échec, abandon) | **existent** : message flash puis redirection vers la fiche de la commande (`src/Controller/FakePaymentController.php`) | — |
| Indicateur d'étapes du tunnel ; page de confirmation dédiée | **manque** | — |
| Pied de page sans faux liens ni réseaux sociaux | **respecté** ; la grille n'est pas équilibrée (marque, deux navigations, mention) | `base.html.twig` l. 113-153 |

### 1.5 Back-office (priorité 5)

| Élément | État | Où |
| --- | --- | --- |
| Thème | **standard** EasyAdmin ; titre « Sylphéa — Administration » ; pas de favicon | `DashboardController.php` l. 48-52 |
| API de thème native | **disponible** : `Theme` (`primaryColor`, `grays`, `radius`, `font`), `setFaviconPath`, `setDefaultColorScheme`, `addCssFile`. **Piège :** `font('chaîne')` charge depuis Bunny Fonts (CDN). | `vendor/easycorp/easyadmin-bundle/src/Config/Theme.php` l. 115, 189, 228 |
| Tableau de bord | 4 compteurs cliquables (à expédier, en attente, ruptures, stock faible) | `templates/admin/dashboard.html.twig` |
| Définitions des compteurs de stock | **incohérentes** : `compterEnRupture()` compte les produits actifs **ou non** à stock 0 ; `compterActifsStockFaible(3)` compte les actifs à stock ≤ 3, **ruptures comprises** (double comptage) | `ProductRepository.php` l. 205-225 |
| Ventes, dernières commandes, répartitions, évolution, raccourcis | **manquent** | — |
| Produits : miniature, prix formaté (`MoneyField`), filtres (catégorie, actif, stock), suppression protégée, ajustement du stock | **existent** | `src/Controller/Admin/ProductCrudController.php` |
| Produits : lien vers la fiche publique, badges de stock, aperçu du fichier choisi | **manquent** (stock en `IntegerField` brut, l. 174) | — |
| Produits : `BooleanField` « Actif » | interrupteur en liste, **bascule immédiate sans confirmation** | l. 177 |
| Catégories : nombre de produits (tous) | **existe** ; **manquent** : nombre de produits actifs, lien vers le catalogue public | `CategoryCrudController.php` l. 127-129 |
| Commandes : lecture seule, détail des lignes et de l'adresse, transitions affichées selon `peutAppliquer()`, paiement manuel | **existent** | `OrderCrudController.php` l. 85-107, 182-217 |
| Commandes : badges de statut sémantiques | **manquent** (`ChoiceField::renderAsBadges()` sans couleurs, l. 189-190) | — |
| Commandes : distinction compte client / e-mail copié | **manque** : « Client » affiche l'e-mail du compte (`templates/admin/champ/client.html.twig` l. 4) et « Email de commande » l'e-mail copié ; deux adresses côte à côte, indiscernables | — |
| Utilisateurs : nombre de commandes, date d'inscription, garde-fous de rôles (`setDisabled($estSoi)`, rôles inconnus réinjectés, journalisation) | **existent** | `UserCrudController.php` |
| Utilisateurs : badge « Client » | **manque** (seul « Administrateur » apparaît) | — |
| Index de `customer_order` | `status`, `(user_id, created_at)`, `payment_reference` (unique) ; colonne `paid_at` disponible | base |

### 1.6 Enquête : une adresse e-mail dans le champ « Nom »

- **Constat (lecture seule)** : un compte réel, créé par l'inscription le 2026-12-08 à 15:09:59 (`roles = ["ROLE_USER"]`), a `last_name` égal à son adresse e-mail. `first_name` est correct. Les comptes de démo `admin@example.com` (« Admin Démo ») et `client@example.com` (« Claire Martin ») sont corrects. **Aucune donnée n'a été modifiée.**
- **Correspondance des champs : pas de bug.** `InscriptionType` associe `nom` à `autocomplete="family-name"` et `InscriptionService::inscrire()` écrit `setLastName(trim($donnees->nom))`. Le formulaire `HEAD` (avant l'arbre de travail actuel) faisait déjà ce mappage.
- **Garde-fou postérieur au compte** : la contrainte `Regex('/^[^@]*$/u')` sur `prenom` et `nom` (`src/Dto/Inscription.php` l. 33 et 37) n'existe que dans l'arbre de travail non commité, postérieur aux commits du 2026-12-08 à 18:57 et 19:01. Le compte a donc été créé **sans** ce contrôle.
- **Cause la plus probable : remplissage automatique par un gestionnaire de mots de passe.** Le champ texte qui précède immédiatement le mot de passe est « Nom » (ordre : email, prénom, nom, mot de passe), et aucun champ ne porte `autocomplete="username"`. Les gestionnaires qui appliquent l'heuristique « identifiant = dernier champ texte avant le mot de passe » y écrivent l'identifiant. Une saisie manuelle n'est pas exclue, mais elle est moins probable. Le cas ne se reproduit pas sans navigateur.
- **Correctifs proposés (lot 7)** :
  1. réordonner le formulaire (Prénom, Nom, puis Email **immédiatement avant** le mot de passe) ;
  2. garder `autocomplete="email"`, puis passer à `username` si un essai en navigateur montre encore un mauvais placement ;
  3. conserver le garde-fou « @ ».
  
  Correction du compte : par l'utilisateur lui-même, dans `/admin` (Utilisateurs, modifier, champ « Nom » éditable), ou par une future page « Modifier mon profil » (à décider).
- Écart mineur relevé : l'inscription stocke `["ROLE_USER"]`, alors que l'ADR 0005 dit que `ROLE_USER` est implicite (`[]` dans les fixtures). C'est sans effet fonctionnel (`UserCrudController::updateEntity()` le gère), donc aucune reprise de données.

### 1.7 Pages d'erreur (priorité 6)

| Élément | État | Où |
| --- | --- | --- |
| Socle autonome (n'étend pas `base.html.twig` ; ni session, ni base, ni panier) | **existe** | `templates/bundles/TwigBundle/Exception/_page_erreur.html.twig` ; `PagesErreurTest` (4 tests, `debug => false`) |
| 404 personnalisée | **existe**, mais sobre : un titre, un texte, un seul bouton (« Retour à l'accueil ») | `error404.html.twig` |
| 403, 429, 500 | page générique `error.html.twig` | — |
| 429 de la recherche | texte brut (`CatalogueController`) ; 429 de l'inscription = formulaire avec message (`SecuriteController` l. 102-105) | — |
| Aperçu en dev sans désactiver le debug | **disponible** : `/_error/{code}` (`config/routes/framework.yaml`) | — |

### 1.8 Transverse (priorité 7)

- **Ancien nom** : aucune occurrence de « Les Flûtes Magiques » dans `templates/` (e-mails compris), `src/`, `config/` et `assets/`. Il ne reste que des mentions **historiques** voulues : `README.md` l. 9, `CLAUDE.md` l. 9, `PLAN.md` l. 21, `docs/architecture/overview.md` l. 3, ADR 0005 et 0006, `.claude/MEMORY.md`, et les tests garde-fous `MarqueSylpheaTest` et `IdentiteVisuelleGardeFousTest`. Rien à corriger ; une vérification suffit.
- **Tests navigateur** : **aucun outil** installé (ni `symfony/panther`, ni Chrome, ni `zenstruck/browser`) ; Lighthouse indisponible (`performance-sylphea.md` l. 66). Les tests Live existent en PHP (`InteractsWithLiveComponents`, `tests/Twig/Components/`).
- **Mesure de performance** : `bin/mesurer-perf.sh` est disponible. Rappel : 1,6 à 1,7 s par page en dev (montage 9p et debug), **donc environ 1,6 s par requête Live** : la recherche prédictive paraîtra lente **en dev** (environ 20 ms en prod). Le choix « dépôt dans WSL natif et/ou `APP_DEBUG=0` », déjà ouvert, devient plus pressant.
- **CSP actuelle** : `object-src 'none'; base-uri 'self'; frame-ancestors 'none'` (`docker/nginx/default.conf` l. 23) ; aucun `style-src`. Le garde-fou « pas d'attribut `style` » s'applique à `templates/` hors `emails/`, `admin/` et `bundles/`.

---

## 2. Invariants à préserver (tous les lots)

- Montants en **centimes `int`** ; saisie en euros convertie par lecture de chaîne (`CatalogueQuery::convertirEnCentimes()`), jamais de `float` ; affichage par le filtre `|prix`.
- **UUIDv7** pour toute nouvelle entité (le plan n'en crée aucune).
- Snapshot `OrderItem` immuable ; ni l'adresse de la commande ni l'e-mail copié ne sont éditables.
- Statut modifié **uniquement** par le workflow `order_process` (`CommandeAdminService`, `PaiementService`) ; garde-fous `NoDirectSetStatusTest`, `->apply(` absent de `src/Controller/`.
- `PaymentGatewayInterface` inchangée ; paiements toujours présentés comme **simulés**.
- **Aucune migration**, aucun rechargement de fixtures, aucune modification de données sans accord explicite (lot 6).
- Aucun `fetch()` ni XHR manuel ; aucun Node, npm, React ou Vue ; AssetMapper seul.
- Aucun attribut `style` dans les gabarits de la boutique ; aucune ressource externe (CDN, polices distantes, `data:` en CSS).
- Images produits par le filtre `miniature_produit` ; aucun média existant supprimé.
- Sélecteurs et libellés testés conservés : `ul.grille li` (aucun `li` dans une carte), `.pagination`, « Page X sur Y », `.nb-resultats`, `.compteur-panier .badge`, `a[href="/admin"]`, `.flash-*`, `#erreur-*`, `.lignes-panier`, `.ligne-panier`, `.recap-panier`, `.tableau-commandes`, `.actions-paiement button`, « Rupture de stock », « En stock », « Votre panier est vide », « Banque factice », « Passer la commande », `button.bouton-menu[aria-controls="navigation-principale"]`, `main#contenu`, `a[href="#contenu"]`.
- Tout en français ; `declare(strict_types=1);` ; contrôleurs maigres ; injection par promotion `private readonly`.

---

## 3. Décisions proposées (détail et alternatives dans l'ADR 0007)

1. **Deux Live Components** (`RechercheEntete`, `CatalogueProduits`) et un **service de lecture unique** (`LectureCatalogue` + objet valeur `CritereCatalogue`). Les contrôleurs gardent le rendu serveur complet et le 404 sur URL falsifiée.
2. **Recherche MariaDB** : `LIKE` à paramètres liés, appuyé sur la collation `_ai_ci` existante (accents et casse) et protégé par un test garde-fou de collation. Pas de colonne normalisée ni de `FULLTEXT` : **aucune migration**. Au moins 2 caractères, 6 produits et 3 catégories au plus, préfixes d'abord. Tolérance aux fautes facultative : Levenshtein sur un vocabulaire en cache, seulement en l'absence de résultat.
3. **URL** : `LiveProp(url: true)`, en `replaceState` natif. La catégorie reste une navigation par lien (entrée d'historique), la pagination garde des `href` réels, la page revient à 1 à chaque modification d'un filtre, et une saisie de prix invalide n'est jamais écrite dans l'URL.
4. **Bornes de prix** : `MIN`/`MAX` sur les produits actifs de la collection courante, indépendants des autres filtres, arrondis à l'euro par `intdiv`. Le texte indicatif « 100000 » est supprimé.
5. **Filtres sans bouton** : délais de 300 ms (texte) et 500 ms (prix), compteur en `aria-live`, bouton « Appliquer » dans un `<noscript>`.
6. **Back-office** : API `Theme` native, toujours avec `Font::Inter` (jamais une chaîne) ; `admin.css` importée par l'entrée `admin` ; gabarits de champ pour les badges ; aucun fichier de `vendor/` touché.
7. **Tableau de bord** : définitions de l'ADR 0007 § 7. Ventes simulées = `paid` + `shipped` par `paid_at`, remboursées à part. Ruptures = actifs à stock 0. Stock faible = actifs de 1 à 3, ruptures exclues. Graphiques en SVG serveur, avec un tableau équivalent.
8. **Erreurs** : gabarits 403, 404, 429 et 500 sur le socle autonome ; le 429 de la recherche passe par `error429`.

---

## 4. Lots ordonnés

Chaque lot se termine par `verificateur` (lints, PHPStan, tests concernés), avec la liste cumulée des fichiers. La suite complète tourne en fin des lots 3, 13 et 17.

### Lot 0 — Préalables et mesure « avant » (S)

- **Objectif :** figer une référence de performance et l'état de la suite avant toute modification.
- **Agents :** `devops` (mesure), `verificateur` (suite complète).
- **Fichiers :** `docs/devops/mesures-perf/refonte-ux-avant.md` (créé, `devops`).
- **Mesure :** `bin/mesurer-perf.sh` sur la stack actuelle (variante A), avec `PERF_PAGES="/catalogue?q=ocarina /catalogue/categorie/ocarina /connexion /admin"`. Pour `/admin`, à défaut de session, noter seulement la redirection. Garder 127.0.0.1, jamais `localhost`.
- **Critères d'acceptation :** médianes et p95 consignées ; suite verte (634 tests au dernier passage) ; PHPStan sans erreur.

### Lot 1 — Socle de lecture du catalogue (S à M)

- **Objectif :** donner aux deux composants et aux contrôleurs une seule porte d'entrée de lecture, bornée, sans N+1.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `src/Dto/CritereCatalogue.php` (créé, `final readonly`) ;
  - `src/Service/Catalogue/LectureCatalogue.php` (créé : `paginer(CritereCatalogue, int $parPage)`, `suggestions(string $q): Suggestions`, `bornesPrix(?Category)`) ;
  - `src/Dto/Suggestions.php` (créé) ;
  - `src/Repository/ProductRepository.php` (modifié : `paginerActifs(CritereCatalogue, int $parPage)`, `suggererParNom(string $q, int $limite)`, `bornesPrix(?Category)`) ;
  - `src/Repository/CategoryRepository.php` (modifié : `rechercherCollections(string $q, int $limite)`, catégories ayant un produit actif) ;
  - `src/Controller/CatalogueController.php` (modifié : construit le critère depuis `CatalogueQuery`) ;
  - `tests/Repository/ProductRepositoryTest.php`, `tests/Repository/CategoryRepositoryTest.php` (modifiés), `tests/Architecture/CollationRechercheTest.php` (créé).
- **Décisions :** classement `CASE WHEN p.name LIKE :debut THEN 0 ELSE 1 END`, puis `p.name`, puis `p.id` ; échappement existant (`!`) réutilisé et non dupliqué (méthode privée commune) ; `bornesPrix()` en une requête `SELECT MIN, MAX` sur `p.active = true` (et la catégorie) ; `null` si aucun produit.
- **Risques :** régression du tri ou de la pagination au changement de signature (les tests `CatalogueTriFiltreTest` et `CataloguePrixTest` doivent rester verts **sans modification**) ; collation différente sur un autre serveur (test garde-fou).
- **Critères d'acceptation :**
  - « ceramique » et « CÉRAMIQUE » trouvent les ocarinas en céramique ;
  - « oc » renvoie au plus 6 produits, tous actifs, ceux dont le nom commence par « Oc » d'abord ;
  - un produit inactif n'est jamais renvoyé ;
  - `%`, `_` et `!` saisis sont neutralisés ;
  - `bornesPrix(null)` = `[600, 34 900]` sur le jeu de démo ; par catégorie, bornes de la catégorie ; catégorie sans produit actif → `null` ;
  - `suggestions()` exécute exactement 2 requêtes SQL (comptées avec le collecteur `db` du profiler) ;
  - le test de collation échoue si une colonne n'est pas `_ai_ci`.

### Lot 2 — Recherche prédictive dans l'en-tête (M)

- **Objectif :** suggestions pendant la frappe, selon le motif combobox de WAI-ARIA (APG, « combobox with listbox popup »), sur toutes les pages, sans `fetch()`.
- **Agents :** `dev-symfony` → `testeur` → `auditeur-securite`.
- **Fichiers :**
  - `src/Twig/Components/RechercheEnteteComponent.php` (créé) ;
  - `templates/components/RechercheEntete.html.twig` (créé) ;
  - `assets/controllers/combobox_controller.js` (créé, Stimulus, environ 120 lignes) ;
  - `templates/base.html.twig` (modifié : le formulaire `GET` enveloppe le composant) ;
  - `assets/styles/composants.css` (modifié) ;
  - `config/packages/framework.yaml` (modifié : limiteur `suggestions`) ;
  - `tests/Twig/Components/RechercheEnteteTest.php` (créé) ;
  - `tests/Controller/NavigationEtPiedTest.php` (adapté si nécessaire).
- **Décisions :**
  - **HTML :** le champ est un `input type="search" name="q" role="combobox" aria-autocomplete="list" aria-expanded aria-controls="recherche-suggestions" aria-activedescendant`, avec `data-model="debounce(300)|q"`. La liste `div#recherche-suggestions[role="listbox"]` contient une option par suggestion : `a[role="option"][id][aria-selected][tabindex="-1"][href]`, sans élément interactif imbriqué, avec miniature `alt=""` en 48 × 48 (`product_thumb`), nom, catégorie et prix `|prix`. Viennent ensuite un groupe « Collections » (au plus 3 options), puis, **hors de la liste**, un bouton de soumission « Voir tous les résultats » qui envoie le formulaire. Une région `role="status"` annonce « 6 suggestions disponibles » ou « Aucune pièce ne correspond à « … » ».
  - **États :** moins de 2 caractères → liste absente et aucune requête SQL. Chargement → `data-loading="addClass(chargement)"` et `aria-busy="true"` sur la liste, sans changement de hauteur. Vide → message et lien vers le catalogue. Limite atteinte → message, sans requête SQL.
  - **Clavier (Stimulus) :**
    - ↓ et ↑ : déplacent l'option active (`aria-activedescendant`, `aria-selected`), avec retour au début ; Début et Fin dans la liste ;
    - Entrée sur une option : `click()` du lien, donc visite Turbo ; Entrée sans option : soumission normale ;
    - Échap : ferme la liste au premier appui et efface le champ au second ;
    - fermeture au clic extérieur, à la perte du focus et sur `turbo:before-cache` ;
    - après chaque rendu Live, crochet `render:finished` obtenu par l'événement `live:connect`, réinitialisation de l'option active.
  - **Croix d'effacement :** `button type="button"` « Effacer la recherche », rendu `hidden` par le serveur et affiché par Stimulus quand le champ n'est pas vide. Elle vide le champ, déclenche `input` et rend le focus au champ.
  - **Mobile :** la liste s'affiche dans le panneau `#navigation-principale`, pleine largeur.
  - **Limiteur `suggestions` :** 120/min/IP, consommé seulement si `q` compte au moins 2 caractères ; `CleLimiteur::depuisIp()`.
  - **Sécurité :** `q` borné à 80 caractères ; tout passe par l'échappement Twig (aucun `|raw`) ; produits inactifs exclus par le dépôt.
- **Risques :** environ 1,6 s par requête Live en dev (voir § 1.8) ; une frappe rapide annule les requêtes précédentes (comportement natif de Live, à vérifier) ; interférence avec les touches de l'instrument (la garde des champs de saisie existe déjà) ; double identifiant si l'en-tête est rendu deux fois (non) ; taille du HTML de chaque page (le composant vide pèse moins de 1 Ko).
- **Critères d'acceptation :**
  - sans JavaScript, la soumission mène à `/catalogue?q=…` (test existant vert) ;
  - rendu avec `q = "o"` : aucune option et 0 requête SQL ;
  - `q = "oc"` : au plus 6 options produit, chacune avec nom, catégorie, prix et `href="/produit/{uuid}"`, et aucune option pour un produit inactif ;
  - `q = "pipe"` : option de collection vers `/catalogue/categorie/pipeau` ;
  - attributs ARIA présents et identifiants uniques ;
  - « Voir tous les résultats » soumet vers `/catalogue?q=oc` ;
  - la 121e requête dans la minute affiche le message de limite sans requête SQL (jetons préconsommés par `limiter.suggestions`, jamais par une boucle HTTP : règle du 2026-12-08) ;
  - test garde-fou : aucun `fetch(` ni `XMLHttpRequest` dans `assets/` hors `assets/vendor/` ;
  - contrôle manuel au clavier et avec NVDA ou Narrateur (liste de vérification du lot 16).

### Lot 2b — Tolérance aux fautes simples (facultatif, S à M, décision de l'utilisateur)

- **Objectif :** proposer un résultat quand une faute de frappe donne zéro résultat.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :** `src/Service/Catalogue/CorrecteurRecherche.php` (créé), `LectureCatalogue` (modifié), gabarits `RechercheEntete` et `CatalogueProduits` (mention de la correction), `tests/Service/CorrecteurRechercheTest.php` (créé).
- **Décisions :** ADR 0007 § 2 (normalisation par `\Transliterator`, distance ≤ 1, ou ≤ 2 pour les mots d'au moins 7 lettres, vocabulaire en `cache.app` pendant 10 min, une seule nouvelle requête, jamais pour un mot de moins de 4 lettres).
- **Risques :** corrections absurdes (vocabulaire réduit, donc peu probables) ; cache périmé après une modification en back-office (au plus 10 min, acceptable).
- **Critères d'acceptation :** « ocarnia » donne les ocarinas avec la mention « recherche corrigée » ; un mot exact n'est jamais corrigé ; « do » n'est jamais corrigé ; au plus 1 requête de vocabulaire par période de cache.

### Lot 3 — Catalogue à filtres dynamiques (M à L)

- **Objectif :** filtres appliqués sans bouton, URL synchronisée, chargement sans saut de mise en page, repli sans JavaScript.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `src/Twig/Components/CatalogueProduitsComponent.php` (créé) ;
  - `templates/components/CatalogueProduits.html.twig` (créé, reprend `_filtres.html.twig` et la grille) ;
  - `templates/catalogue/liste.html.twig` (modifié : en-tête et bandeau seulement ; le compteur passe dans le composant) ;
  - `templates/catalogue/_filtres.html.twig` (fusionné dans le composant ou inclus par lui) ;
  - `assets/controllers/depliant_controller.js` (créé, panneau des filtres sur mobile ; le comportement du lot 4 est factorisé) ;
  - `assets/styles/composants.css`, `assets/styles/pages.css` (modifiés) ;
  - `src/Controller/CatalogueController.php` (modifié) ;
  - `tests/Twig/Components/CatalogueProduitsTest.php` (créé) ;
  - `CatalogueControllerTest`, `CatalogueTriFiltreTest`, `CataloguePrixTest`, `RechercheCatalogueTest` (verts, adaptés seulement si la structure l'impose).
- **Décisions :**
  - **Propriétés :** `categorieId` (non modifiable, fixée au `mount`) ; `q`, `tri` (chaîne, ramenée par `tryFrom`), `enStock`, `prixMin` et `prixMax` (chaînes valides seulement), `page`, en `url: true`, avec `onUpdated: 'revenirPageUne'` sur tous sauf `page` ; `saisiePrixMin` et `saisiePrixMax` modifiables sans URL, validées à chaque mise à jour.
  - **Délais :** recherche `debounce(300)`, prix `debounce(500)`, tri et case à cocher immédiats.
  - **Filtres actifs :** une puce par filtre (« Prix ≥ 25 € ✕ », « En stock ✕ », « Recherche : « buis » ✕ », « Tri : prix croissant ✕ »), chacune `a[href]` (URL sans ce filtre, repli) avec `data-action="live#action:prevent"` et `data-live-action-param="retirer"`. Puis le bouton « Tout réinitialiser ».
  - **Compteur :** `p.nb-resultats[aria-live="polite"]`, même texte qu'aujourd'hui.
  - **Chargement :** `data-loading="addClass(chargement)"` sur la grille (opacité réduite, `min-height` gardé) et `aria-busy`. Aucune animation hors des jetons ; `prefers-reduced-motion` respecté.
  - **Bornes :** § 3, point 4 ; aide « De 6 € à 349 € dans cette collection ».
  - **Mobile (moins de 48 rem) :** bouton « Filtrer » suivi du nombre de filtres actifs, `aria-expanded` et `aria-controls`. Le panneau se déplie sous le bouton, sans fenêtre modale ; il est déplié sans JavaScript.
  - **Repli sans JavaScript :** le formulaire `GET` complet, avec « Appliquer » dans `<noscript>`.
  - Les cartes gardent leur `AddToCartButton` avec un identifiant stable (`ajout-liste-{uuid}`) ; le produit est passé au `mount`, donc pas de requête par carte.
- **Risques :**
  - lecture initiale des propriétés `url: true` non modifiables à vérifier : le `mount` reçoit de toute façon le critère validé par le contrôleur ;
  - rendu des composants enfants après une modification du parent (nombre de requêtes à mesurer) ;
  - régression des sélecteurs testés ;
  - conflit entre la recherche de l'en-tête et le champ de recherche du catalogue (identifiants distincts ; l'en-tête soumet vers `/catalogue`) ;
  - restauration de l'instantané Turbo après « Précédent » (contrôle en navigateur).
- **Critères d'acceptation :**
  - changer le tri vers « prix croissant » réordonne la grille, place `tri=prix-croissant` dans l'URL et remet la page à 1 ;
  - saisir « 25 » dans le minimum filtre à 25 € inclus ;
  - saisir « abc » affiche l'erreur à côté du champ, laisse l'URL inchangée et ne produit **ni 404 ni 500** ;
  - un minimum supérieur au maximum donne une erreur sans filtrer ;
  - recharger l'URL obtenue redonne la même grille (rendu serveur) ;
  - `GET /catalogue?tri=inconnu` donne toujours un 404 ;
  - retirer une puce enlève le paramètre ; réinitialiser ramène à l'URL de la collection ;
  - aucun résultat → état vide avec réinitialisation ;
  - `ul.grille li` compte toujours 9, puis le reste ;
  - au plus 6 requêtes SQL par rendu Live ;
  - aucun attribut `style` ;
  - `placeholder="100000"` absent.

### Lot 4 — Navigation et menu utilisateur (S)

- **Objectif :** un menu de compte clair selon le profil, le guide accessible, un bouton audio à l'état explicite.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `templates/base.html.twig` ;
  - `templates/_partiels/menu_utilisateur.html.twig` (créé) ;
  - `assets/controllers/depliant_controller.js` (lot 3, réutilisé) ou `menu_controller.js` généralisé ;
  - `assets/controllers/son-interrupteur_controller.js` (libellé visible) ;
  - `assets/styles/base.css` ;
  - `src/Controller/Admin/DashboardController.php` (« Retour à la boutique » vers `app_accueil`, plus un lien dans le menu utilisateur d'EasyAdmin) ;
  - `tests/Controller/NavigationEtPiedTest.php`.
- **Décisions :**
  - motif **« disclosure »** (bouton `aria-expanded` et `aria-controls`, puis liste de liens), **pas** `role="menu"` (motif d'application selon l'APG) ;
  - visiteur : « Se connecter », « Créer un compte » ;
  - client : « Mon compte », « Mes commandes », « Déconnexion » (formulaire `POST` et jeton conservés) ;
  - administrateur : en plus, « Administration » sous `is_granted('ROLE_ADMIN')` (serveur inchangé), avec la mention « (connexion complète requise) » si la session vient de « Rester connecté » (`is_granted('IS_AUTHENTICATED_FULLY')` faux) ;
  - sur mobile, les entrées restent à plat dans le panneau existant ;
  - « Guide » dans la navigation principale ;
  - bouton son : libellé visible « Son coupé » ou « Son activé », mis à jour avec `aria-pressed` ;
  - le son reste coupé par défaut.
- **Risques :** tests qui comptent les liens de l'en-tête (`testUnSeulLienActifDansLEnTete`) ; ordre DOM et ordre visuel (règle de mémoire : ne pas écraser `collectionsNav`, `routeCourante`, `slugNavCourant` ni `estConnecte` dans les gabarits enfants).
- **Critères d'acceptation :**
  - `a[href="/admin"]` présent pour un administrateur, absent pour un client et un visiteur (tests existants) ;
  - `/admin` donne toujours 403 à un client et redirige un visiteur ;
  - sans JavaScript, le menu utilisateur est déplié (aucun `hidden` posé par le serveur) ;
  - Échap ferme le menu et rend le focus au bouton ;
  - un seul `aria-current="page"` ;
  - le texte visible du bouton son change à la bascule ;
  - lien `/guide` dans l'en-tête.

### Lot 5 — Carte produit en composant, accueil et grilles (S à M)

- **Objectif :** des cartes alignées et réutilisables, et un accueil plus éditorial sans ligne orpheline.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `templates/components/CarteProduit.html.twig` (créé, Twig Component anonyme : `produit`, `niveauTitre`, `prioritaire`, `visible`, `contexte`) ;
  - `templates/catalogue/_carte_produit.html.twig` (supprimé après remplacement, ou conservé comme simple relais d'inclusion pendant la transition) ;
  - `templates/components/CatalogueProduits.html.twig`, `templates/accueil/index.html.twig`, `templates/catalogue/detail.html.twig` (utilisation) ;
  - `templates/components/AddToCartButton.html.twig` (en mode compact, mention de rupture **avant** le bouton) ;
  - `assets/styles/composants.css` et `pages.css` ;
  - `tests/Controller/AccueilControllerTest.php`, `tests/Architecture/IdentiteVisuelleGardeFousTest.php`.
- **Décisions :**
  - titres complets (suppression de `line-clamp` sur `.carte-titre`) ; alignement par `display: grid`, `grid-template-rows: subgrid` ou `margin-top: auto` sur la zone d'achat ;
  - grilles de 4 éléments (Nouveautés, suggestions) : classe `grille-quatre`, en 1, puis 2, puis **4** colonnes à partir de 64 rem, donc jamais 3 + 1 ;
  - collections « immersives » : grande image `product_medium` en `object-fit: cover` avec un voile dégradé (texte AA sur le voile, ratio à ajouter au tableau de l'ADR 0006 § 2.2) ;
  - section « L'art du souffle » avec un encart « Essayez l'instrument », qui renvoie vers la fiche de la nouveauté la plus récente avec l'ancre `#instrument-titre` (donnée existante, aucun produit codé en dur) ;
  - retour visuel à l'ajout : classe `ajout-reussi` pendant 2 s (animation sur les jetons, coupée par `prefers-reduced-motion`) ;
  - mention de démonstration conservée.
- **Risques :** tests reposant sur l'inclusion du partiel ; `ul.grille li` (aucun `li` dans le composant) ; textes éditoriaux à valider par l'utilisateur.
- **Critères d'acceptation :**
  - aucun `a a`, `a button`, ni `button a` dans les pages (test DOM) ;
  - aucun `line-clamp` pour `.carte-titre` dans les CSS (test garde-fou) ;
  - Nouveautés : 4 cartes et une règle à 4 colonnes ;
  - « Rupture de stock » précède le bouton dans le DOM ;
  - le lien vers l'instrument mène à une fiche active ;
  - un seul `h1` par page ;
  - tests existants de l'accueil verts.

### Lot 6 — Bannières de collection et illustrations GD v5 (M ; application aux produits existants : décision de l'utilisateur)

- **Objectif :** des visuels plus éditoriaux (céramique émaillée, bois veiné) et des bannières pour Catalogue et chaque collection, sans image codée en dur par catégorie.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `src/Factory/IllustrationInstrumentGenerator.php` (modifié : version `v5`, nom de fichier `md5('illustration-v5|'.$nom)`) ;
  - `src/Repository/CategoryRepository.php` (modifié : jusqu'à 3 images par collection, même fonction de fenêtre `ROW_NUMBER() <= 3`) ;
  - `src/Dto/ApercuCollection.php` (modifié : `list<string> $images`) ;
  - `templates/catalogue/liste.html.twig` (bannière : mosaïque des images de la collection, ou d'une image par collection sur `/catalogue`, avec l'ornement) ;
  - `src/Command/RegenererIllustrationsCommand.php` (créé, **seulement si l'utilisateur l'accepte**) ;
  - `tests/Factory/IllustrationInstrumentGeneratorTest.php`, `tests/Command/RegenererIllustrationsCommandTest.php`.
- **Décisions :**
  - les bannières sont **calculées à partir des images existantes** des produits actifs : aucune image de catégorie en base (pas de migration), extensible à toute nouvelle collection ;
  - aucune ressource externe ; aucun fichier supprimé ;
  - commande `app:illustrations:regenerer` :
    - simulation par défaut (`--dry-run`), écriture explicite avec `--appliquer` ;
    - ne touche que les produits dont `image_filename` est **exactement** le nom de fichier généré `v4` pour leur nom (illustrations de démo), **jamais** une image envoyée par l'administration ;
    - écrit le nouveau fichier `v5`, met à jour `image_filename` dans une transaction et laisse les anciens fichiers en place ;
    - sans accord de l'utilisateur, les `v5` ne servent qu'au prochain chargement des fixtures.
- **Risques :** modification de données (accord requis) ; temps de génération GD (environ 1 s par image) ; première génération des miniatures Liip (66 à 115 ms par image).
- **Critères d'acceptation :**
  - WebP 900 × 900 déterministe ; deux noms donnent deux images ;
  - la simulation liste les produits concernés sans rien écrire ;
  - `--appliquer` ne modifie que ces produits, et les fichiers `v4` existent toujours ;
  - la bannière d'une collection sans image affiche l'ornement seul ;
  - aucun nom de catégorie dans les gabarits ni dans le CSS.

### Lot 7 — Fiche produit, connexion et inscription (S)

- **Objectif :** des formulaires de compte robustes au remplissage automatique ; une fiche vérifiée au clavier et au toucher.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `src/Form/InscriptionType.php` (ordre des champs) et `templates/securite/inscription.html.twig` (fieldsets : « Vous » avec prénom et nom, « Identifiants » avec email, mot de passe et confirmation) ;
  - `templates/securite/connexion.html.twig` et `assets/controllers/visibilite-mot-de-passe_controller.js` (créé, ou réutilisation de `mot-de-passe_controller.js` en mode simple) ;
  - `templates/catalogue/_instrument.html.twig` et `assets/styles/pages.css` (retouches) ;
  - `tests/Controller/SecuriteControllerTest.php`.
- **Décisions :**
  - § 1.6 ;
  - bouton afficher/masquer `type="button"`, `aria-pressed` et `aria-controls` ; le champ redevient `type="password"` à la soumission et sur `turbo:before-cache` (gestionnaires de mots de passe) ;
  - `autocomplete` inchangés (`username` et `current-password` à la connexion) ;
  - **pas** de lien « mot de passe oublié » (fonctionnalité absente, voir [propositions](propositions-evolution.md) § 5) ;
  - instrument : touches visibles (`kbd`), cibles d'au moins 44 px, mention « Simulation sonore » conservée, aucune promesse sur le timbre réel.
- **Risques :** tests qui envoient le formulaire par position (non, par nom : à vérifier) ; règle `form:not(...)` de la CSS globale.
- **Critères d'acceptation :**
  - dans le DOM d'inscription, le champ email précède immédiatement le premier mot de passe ;
  - un nom contenant « @ » est refusé (message en français) ;
  - la bascule de la connexion porte `aria-pressed` ;
  - aucun champ `type="text"` ne reste après la soumission (contrôle en navigateur) ;
  - les tests d'inscription et de connexion sont verts.

### Lot 8 — Panier, tunnel et paiement (S à M)

- **Objectif :** se repérer dans le tunnel et lire clairement l'issue du paiement simulé.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `templates/_partiels/etapes_commande.html.twig` (créé) ;
  - `templates/panier/index.html.twig`, `templates/commande/index.html.twig`, `templates/paiement/factice.html.twig`, `templates/compte/commande.html.twig` (modifiés) ;
  - `assets/styles/pages.css` ;
  - `tests/Controller/PaiementControllerTest.php`, `CommandeControllerTest.php`.
- **Décisions :**
  - étapes « Panier », « Livraison », « Paiement », « Confirmation », dans un `<ol aria-label="Étapes de la commande">` avec `aria-current="step"` ;
  - sur la fiche de la commande :
    - commande `paid` : bloc « Paiement accepté (simulation) » avec le récapitulatif et l'adresse de confirmation ;
    - commande `pending_payment` après un échec : bouton « Réessayer le paiement » (formulaire `POST` existant `app_paiement_demarrer`) ;
    - commande `cancelled` après un abandon : lien vers le catalogue ;
  - **aucune** modification des contrôleurs, du workflow, de la passerelle ni des routes ;
  - libellés de flash inchangés (testés).
- **Risques :** sélecteurs testés (`.actions-paiement button`, « Banque factice ») ; état « Confirmation » déduit du statut seulement (aucune donnée de session).
- **Critères d'acceptation :** un seul `aria-current="step"` par page du tunnel ; les trois scénarios de paiement donnent le bloc attendu ; tests verts ; aucune nouvelle route (`debug:router` inchangé hors `/_components`).

### Lot 9 — Pied de page (S)

- **Objectif :** une grille équilibrée, factuelle, sans faux lien.
- **Agents :** `dev-symfony`.
- **Fichiers :** `templates/base.html.twig`, `assets/styles/base.css`, `tests/Controller/NavigationEtPiedTest.php`.
- **Décisions :** quatre blocs (marque et signature ; « La boutique » ; « Votre compte » ; « Informations » : « Bien choisir sa flûte », puis en texte sans lien « Livraison offerte en Belgique » et « Paiements simulés : aucun débit réel »), en 1, puis 2, puis 4 colonnes ; mention de démonstration conservée ; aucun réseau social.
- **Critères d'acceptation :** `testTousLesLiensDuPiedExistent` vert ; aucun `href` externe ni `#` ; pas de défilement horizontal à 320 px (manuel).

### Lot 10 — Thème Sylphéa du back-office (S)

- **Objectif :** un back-office reconnaissable, par les seuls mécanismes natifs d'EasyAdmin 5.
- **Agents :** `admin-crud` → `verificateur`.
- **Fichiers :**
  - `src/Controller/Admin/DashboardController.php` (`configureDashboard()` : `setFaviconPath`, titre avec le monogramme, `setTheme(...)`, schéma de couleurs selon la décision de l'utilisateur) ;
  - `assets/admin.js` (import de `./styles/admin.css`) ;
  - `assets/styles/admin.css` (créé : badges, cartes, graphiques) ;
  - `tests/Controller/Admin/AccesAdminTest.php` (assertions).
- **Décisions :** ADR 0007 § 6 ; `Font::Inter` (enum) ; aucun Cormorant dans le back-office (outil de travail : lisibilité d'abord).
- **Risques :** le titre est rendu brut, donc **constante seulement** ; contraste de l'or en schéma clair (interdit pour le texte) ; régression du CSRF (l'entrée `admin` doit toujours charger `csrf_protection_controller.js`).
- **Critères d'acceptation :** la page `/admin` ne contient ni `bunny.net` ni `googleapis` ; `link[rel="icon"][href="/favicon.svg"]` présent ; test CSRF existant vert ; création et édition d'un produit validées dans le navigateur (CSRF non couvert par les tests, ADR 0005).

### Lot 11 — Tableau de bord (M)

- **Objectif :** un tableau de bord utile, exact, sans donnée inventée.
- **Agents :** `dev-symfony` (requêtes, service, DTO) → `admin-crud` (gabarit) → `testeur`.
- **Fichiers :**
  - `src/Service/Admin/TableauDeBordService.php` (créé) ;
  - `src/Dto/Admin/TableauDeBord.php` et ses sous-DTO `readonly` (créés) ;
  - `src/Repository/ProductRepository.php` (`indicateursStock(int $seuil)` en une requête avec `SUM(CASE …)` ; `compterEnRupture()` et `compterActifsStockFaible()` remplacés) ;
  - `src/Repository/OrderRepository.php` (`syntheseParStatut()`, `ventesParJour(\DateTimeImmutable $depuis)`, `dernieres(int $n)` avec le client joint) ;
  - `src/Repository/OrderItemRepository.php` (`ventesParCategorie()`, `LEFT JOIN` vers produit et catégorie, montants `SUM(unit_price_in_cents * quantity)` entiers) ;
  - `src/Repository/UserRepository.php` (`compterClients()`) ;
  - `templates/admin/dashboard.html.twig` (réécrit) ;
  - `templates/admin/_graphique_barres.svg.twig` (créé) ;
  - `src/Controller/Admin/DashboardController.php` (`index()`) ;
  - `tests/Service/Admin/TableauDeBordServiceTest.php`, `tests/Controller/Admin/TableauDeBordTest.php` (créés).
- **Décisions :**
  - définitions de l'ADR 0007 § 7 ;
  - blocs :
    1. indicateurs cliquables (produits total et actifs, clients, commandes, ventes simulées, à expédier, en attente, ruptures, stock faible) ;
    2. dernières commandes (5, badge de statut) ;
    3. répartition par statut (barres) ;
    4. par catégorie (produits actifs, ventes) ;
    5. évolution sur 30 jours (barres journalières, jours vides à 0, complétés en PHP) ;
    6. raccourcis (nouveau produit, commandes à expédier, produits en rupture) ;
  - liens vers les listes filtrées d'EasyAdmin : `filters[status][value]`, `filters[stock][comparison]=between` (paramètres exacts à vérifier dans `NumericFilter`) ;
  - SVG : `role="img"`, `aria-labelledby` vers le `figcaption`, tableau équivalent dans `<details>` ; hauteurs entières calculées en PHP ;
  - fuseau horaire : regroupement par jour sur `paid_at`, dans le fuseau de l'application (**à vérifier** : les `DATETIME` sont-ils écrits en UTC ou en heure locale ?).
- **Risques :** jeu de démo réduit (6 commandes datées du chargement des fixtures, donc graphique presque vide : c'est l'état réel, il ne faut rien inventer) ; décalage de fuseau ; lenteur en dev.
- **Critères d'acceptation :**
  - sur un jeu de test maîtrisé, ventes = somme des commandes `paid` et `shipped` (au centime près), remboursées affichées à part, commandes annulées, en attente et paniers absentes du total ;
  - produit inactif à stock 0 hors des ruptures ; produit actif à stock 0 compté dans les ruptures et **pas** dans le stock faible ;
  - chaque indicateur cliquable ouvre une liste dont le nombre de lignes égale l'indicateur ;
  - au plus 7 requêtes SQL pour la page ;
  - base sans commande : chaque bloc affiche son état vide, sans erreur ;
  - aucun `float` ;
  - montants affichés par `|prix`.

### Lot 12 — CRUD produits et catégories (S à M)

- **Objectif :** lire l'état du stock d'un coup d'œil et naviguer vers la boutique.
- **Agents :** `admin-crud` (champs, gabarits, actions) → `dev-symfony` (comptage des actifs, aperçu d'image) → `testeur`.
- **Fichiers :**
  - `src/Controller/Admin/ProductCrudController.php`, `src/Controller/Admin/CategoryCrudController.php` ;
  - `templates/admin/champ/badge_stock.html.twig` et `templates/admin/champ/lien_public.html.twig` (créés) ;
  - `src/Repository/CategoryRepository.php` (`compterProduitsParCategorie()` : total et actifs, en un `GROUP BY`) ;
  - `assets/admin.js` (aperçu du fichier choisi : `URL.createObjectURL`, sans réseau) ;
  - tests `ProduitAdminControllerTest`, `CatalogueAdminControllerTest`.
- **Décisions :**
  - badge de stock avec texte : « Rupture » (stock 0, alerte), « Stock faible : N » (1 à 3, avertissement), « En stock : N » (succès) ;
  - action « Voir sur la boutique » (`linkToRoute('app_produit')`, affichée si le produit est actif ; une fiche inactive renvoie 404) ;
  - catégories : colonnes « Produits » et « Actifs », action « Voir la collection » ;
  - « Actif » en liste : selon la décision de l'utilisateur (garder l'interrupteur ou passer à un badge, la modification se faisant alors dans le formulaire) ;
  - messages flash en français (vérifier les traductions d'EasyAdmin en `fr`).
- **Critères d'acceptation :** badges conformes aux trois seuils ; lien public absent pour un produit inactif ; décomptes total et actifs exacts en une requête ; tests existants verts (suppression protégée, ajustement du stock, `MoneyField` en entier).

### Lot 13 — CRUD commandes et utilisateurs (S à M)

- **Objectif :** des statuts lisibles, une distinction nette entre le compte et la copie, des transitions conformes au workflow.
- **Agents :** `admin-crud` → `testeur` (et `dev-symfony` si une requête est nécessaire).
- **Fichiers :**
  - `src/Controller/Admin/OrderCrudController.php`, `src/Controller/Admin/UserCrudController.php` ;
  - `templates/admin/champ/statut_commande.html.twig`, `templates/admin/champ/role_utilisateur.html.twig` (créés) ;
  - `templates/admin/champ/client.html.twig` (modifié) ;
  - `assets/styles/admin.css` ;
  - tests `CommandeAdminControllerTest`, `CommandeTransitionsRefuseesAdminTest`, `UtilisateurAdminControllerTest`.
- **Décisions :**
  - badges de statut, toujours avec pictogramme et libellé traduit (`order.status.*`) : panier gris, en attente ambre, payée verte, expédiée bleue, annulée rouge, remboursée violette (classe propre, contraste AA vérifié) ;
  - « Compte client » : prénom, nom, e-mail du compte et lien vers la fiche ; « E-mail de confirmation (copié à la commande) » pour `customerEmail` ;
  - bloc « Actions possibles » sur la fiche, alimenté par `peutAppliquer()` (déjà utilisé par `displayIf`), complété par « Aucune action possible dans cet état » ;
  - utilisateurs : badge « Client » ou « Administrateur » calculé (ne modifie pas `roles`) ; nombre de commandes aussi sur la fiche ; garde-fous de rôles inchangés.
- **Critères d'acceptation :**
  - les 6 statuts donnent 6 classes distinctes, chacune avec un libellé ;
  - aucun champ de formulaire `status` ;
  - les actions affichées pour chaque statut correspondent à `workflow:dump order_process` (`paid` : expédier et rembourser ; `shipped` : rembourser ; `pending_payment` : annuler et marquer payée ; `cart` : annuler ; `cancelled` et `refunded` : aucune) ;
  - garde-fous `->apply(` et `setStatus` verts ;
  - badge « Client » pour `[]` comme pour `["ROLE_USER"]`.

### Lot 14 — Pages d'erreur (S)

- **Objectif :** des pages d'erreur soignées et cohérentes, toujours autonomes.
- **Agents :** `dev-symfony` → `testeur`.
- **Fichiers :**
  - `templates/bundles/TwigBundle/Exception/_page_erreur.html.twig` (modifié : grand code décoratif, illustration, deux boutons) ;
  - `error403.html.twig`, `error429.html.twig`, `error500.html.twig` (créés), `error404.html.twig` et `error.html.twig` (modifiés) ;
  - `templates/_illustrations/flute_silencieuse.svg.twig` (créé, SVG original, 4 Ko au plus) ;
  - `assets/styles/pages.css` ;
  - `src/Controller/CatalogueController.php` (429 rendu par `error429` avec `Retry-After`) ;
  - `tests/Controller/PagesErreurTest.php` et les tests du limiteur de recherche.
- **Décisions :** grand « 404 » en `p.code-erreur[aria-hidden="true"]` et `h1` textuel (« Page introuvable ») ; boutons « Accueil » (`/`) et « Catalogue » (`/catalogue`) ; aucune requête SQL ni session ; responsive ; debug conservé (aperçu par `/_error/404`, `/_error/403`, `/_error/429`, `/_error/500`).
- **Critères d'acceptation :** les tests existants (pas de session, pas de panier) restent verts pour les 4 codes ; un seul `h1` ; deux liens ; SVG `aria-hidden` ; le 429 de la recherche garde son statut et son `Retry-After`, sans détail interne.

### Lot 15 — Cohérence du nom et documentation (S)

- **Agents :** `redacteur-docs`.
- **Fichiers :** `docs/architecture/overview.md` (recherche, catalogue Live, tableau de bord), `README.md` (fonctionnalités), `docs/architecture/database-schema.md` (inchangé ; le vérifier).
- **Critères d'acceptation :** « Les Flûtes Magiques » n'apparaît qu'en mention historique (§ 1.8) ; `MarqueSylpheaTest` vert.

### Lot 16 — Responsive, accessibilité et tests navigateur (M)

- **Agents :** `dev-symfony` (corrections CSS), `testeur` (tests HTML), `devops` puis `testeur` **si** l'utilisateur accepte un outil navigateur.
- **Contrôles manuels (liste de vérification à consigner par `redacteur-docs` dans `docs/architecture/verification-ux.md`) :**
  - largeurs 360, 390, 768, 1024, 1440 et 1920 px, sans défilement horizontal ; zoom à 200 % ;
  - clavier seul (combobox, filtres, menus, instrument, back-office) ; NVDA ou Narrateur sur la combobox et le compteur ;
  - `prefers-reduced-motion`, `forced-colors`, `prefers-contrast` ;
  - critère 2.4.11 (focus non masqué par l'en-tête collant : `scroll-padding-top`) et critère 2.5.8 (cibles d'au moins 24 px).
- **Tests automatisés sans navigateur :** un seul `h1` ; libellés des champs ; identifiants uniques ; pas d'attribut `style` ; pas de `fetch(`.
- **Option « vrais tests navigateur » (décision de l'utilisateur) :**
  - `symfony/panther` en `--dev`, avec Chromium et chromedriver dans l'**étape dev** de l'image `php` seulement (`devops`, environ 300 Mo de plus, rien en préproduction) ;
  - scénarios : combobox au clavier, URL du catalogue après un filtre et un rechargement, menu mobile, notes de l'instrument jamais bloquées (`pointercancel`, perte du focus).
  
  Sans cet outil, la liste manuelle fait foi.

### Lot 17 — Mesure « après », audit de sécurité et vérification finale (S)

- **Agents :** `devops` (mesure, même protocole qu'au lot 0, fichier `docs/devops/mesures-perf/refonte-ux-apres.md`), `auditeur-securite`, `verificateur`.
- **Points d'audit :**
  - points d'entrée Live `RechercheEntete` et `CatalogueProduits` : propriétés modifiables, bornes, somme de contrôle, limiteurs ;
  - injection par `LIKE` ;
  - XSS dans les suggestions, les puces et le titre brut d'EasyAdmin ;
  - absence de CDN dans le back-office ;
  - produits inactifs jamais exposés ;
  - commande de régénération (lot 6).
- **Critères d'acceptation :** suite complète verte ; PHPStan sans baseline ; `lint:container`, `lint:twig`, `lint:yaml` ; `doctrine:schema:validate` ; **0 migration** générée (`doctrine:migrations:diff` vide) ; `workflow:dump order_process` identique ; écart de TTFB entre les mesures avant et après expliqué (le lot ne doit pas dégrader les pages de plus de 10 % en variante A, à confirmer selon le bruit du montage 9p).

---

## 5. Migrations

**Aucune migration n'est nécessaire.** Recherche (collation existante), filtres et bornes (colonnes existantes), bannières (images des produits), badges et tableau de bord (colonnes et index existants), pages d'erreur : tout repose sur le schéma actuel. Les seules écritures de données envisagées sont celles de la commande facultative du lot 6, qui demande l'accord de l'utilisateur. Un index `(is_active, price_in_cents)` ou `FULLTEXT` ne serait à rediscuter qu'avec un catalogue de plusieurs milliers de produits (`EXPLAIN` à l'appui).

## 6. Décisions qui reviennent à l'utilisateur

1. **Historique du navigateur** : `replaceState` natif (recommandé ; « Précédent » ne parcourt pas chaque filtre) ou une entrée d'historique par filtre (contrôleur supplémentaire, écarté par défaut).
2. **Tolérance aux fautes** (lot 2b) : oui ou non.
3. **Illustrations v5 sur les produits existants** sans recharger les fixtures : accord pour la commande `app:illustrations:regenerer --appliquer` (modifie `image_filename` des seules illustrations de démo, anciens fichiers conservés), ou application au prochain chargement des fixtures seulement.
4. **Back-office** : schéma de couleurs par défaut (clair, sombre ou selon le système) ; interrupteur « Actif » en liste (bascule immédiate) conservé ou remplacé par un badge.
5. **Tests navigateur** : installer Panther et Chromium dans l'image de dev, ou s'en tenir à la liste manuelle.
6. **Seuil de stock faible** (3) et **définition des ventes** (`paid` + `shipped`, remboursées à part) : à confirmer.
7. **Limite `suggestions`** : 120/min/IP proposé.
8. **Compte avec un e-mail dans « Nom »** : correction par l'utilisateur dans `/admin`, ou ajout d'une page « Modifier mon profil » (nouvelle fonctionnalité, sans migration).
9. **Textes éditoriaux** : héros, « L'art du souffle », encart de l'instrument, colonne « Informations » du pied de page (fictifs, à valider ; déjà ouvert dans l'ADR 0006).
10. **« Retour à la boutique »** depuis `/admin` : accueil (proposé) ou catalogue (actuel).
11. **Lenteur du dev** (environ 1,6 s par requête Live) : dépôt dans WSL natif et/ou `APP_DEBUG=0` (déjà ouvert ; conditionne le ressenti de la recherche prédictive en dev).

Choix produit déjà tranchés, à ne pas rouvrir : famille des flûtes (Ocarina, Pipeau, aucune autre catégorie inventée), public de passionnés et collectionneurs, langues futures (anglais, allemand, néerlandais ; tous les nouveaux libellés restent dans les gabarits, prêts pour `translations/`).

## 7. Enchaînement

`verificateur` (lot 0) → lot 1 → lot 2 (→ 2b si accepté) → lot 3 → `verificateur` (suite complète) → lots 4, 5, 6, 7, 8, 9 → lots 10, 11, 12, 13 → `verificateur` (suite complète) → lot 14 → lot 15 → lot 16 → lot 17. Les lots 4 à 9 sont indépendants entre eux une fois les lots 1 et 3 livrés (le lot 5 suppose le composant de catalogue du lot 3). Les lots 10 à 13 sont indépendants du front.

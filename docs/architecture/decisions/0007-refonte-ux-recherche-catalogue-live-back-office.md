# 0007 — Refonte UX : recherche prédictive, catalogue en Live Component, thème et tableau de bord du back-office

- **Date :** 2026-12-13
- **Statut :** accepté (appliquée dans le code de la branche `feature/refonte-ux`, avec les écarts listés en fin de document ; plan d'implémentation : [`plan-refonte-ux-2026-12.md`](../plan-refonte-ux-2026-12.md))
- **Mise à jour :** 2026-12-14 (écarts constatés à la relecture du code, lot 15)
- **Remplace en partie :** [ADR 0006](0006-identite-visuelle-sylphea.md) § 6 (filtres soumis par un bouton « Appliquer », fourchette de prix et recherche « hors périmètre ») et la ligne « Habiller EasyAdmin aux couleurs Sylphéa » de ses alternatives écartées ; [ADR 0005](0005-back-office-easyadmin.md) décision 1 (thème EasyAdmin standard, quatre compteurs)
- **S'appuie sur :** [ADR 0001](0001-modele-de-donnees.md) (aucun champ de caractéristiques, UUIDv7, centimes), [ADR 0002](0002-workflow-order-process-sur-enum.md) (statut jamais modifié hors workflow), [ADR 0004](0004-paiement-factice-et-effets-de-pay.md) (paiements simulés), [ADR 0005](0005-back-office-easyadmin.md) (entrée AssetMapper `admin`, garde-fous)

## Contexte

L'utilisateur demande une refonte UX/UI du front-office et du back-office. Les points les plus structurants sont la recherche prédictive dans l'en-tête, un catalogue filtré sans bouton « Appliquer », et un back-office habillé aux couleurs de Sylphéa avec un vrai tableau de bord. Contraintes : Symfony UX (Live et Twig Components, Turbo, Stimulus), AssetMapper, aucun Node ni `fetch()` manuel, aucune migration destructive (de préférence aucune migration), pas de rechargement des fixtures, workflow et snapshots inchangés, aucun attribut `style` dans les gabarits de la boutique.

Constats vérifiés le 2026-12-13 (code, `vendor/` du conteneur `php`, base de dev en lecture seule) :

- **Recherche actuelle** : formulaire GET de l'en-tête vers `/catalogue?q=` (`templates/base.html.twig`, l. 50-57) ; `ProductRepository::appliquerRecherche()` fait un `LIKE` par mot (6 au plus) sur `name` et `description`, avec les jokers échappés ; limiteur `recherche` (60/min/IP) dans `CatalogueController::limiterRecherche()`, qui renvoie un 429 en **texte brut**.
- **Collation** : `product.name`, `product.description` et `category.name` sont en `utf8mb4_uca1400_ai_ci` (collation par défaut de MariaDB 11.4, ni fixée par une migration ni par `doctrine.yaml`). `LIKE '%ceramique%'` trouve déjà « céramique » : la recherche est **insensible aux accents et à la casse sans colonne normalisée**.
- **Index de `product`** : `PRIMARY`, `(is_active, created_at)`, `category_id`. Aucun index plein texte. 18 produits, dont 17 actifs ; prix actifs de 600 à 34 900 centimes.
- **Live Component 3.8.1** : `UrlMapping` n'a que `as` et `mapPath` ; `live_controller.js` (l. 1752) met l'URL à jour par `history.replaceState()` uniquement. Il n'existe **aucune option `pushState`**.
- **Filtres actuels** : `catalogue/_filtres.html.twig`, formulaire GET avec bouton « Appliquer » ; le champ « Maximum » a le texte indicatif (`placeholder`) « 100000 » (l. 23), qui n'est pas une valeur appliquée. `CatalogueQuery` valide tout et une valeur invalide donne un 404 (`MapQueryString`).
- **EasyAdmin 5.10.4** fournit une API `Theme` native (`primaryColor()`, `grays()`, `radius()`, `font()`), `Dashboard::setFaviconPath()`, `setDefaultColorScheme()` et `Assets::addCssFile()`. **Piège :** `Theme::font('Nom')` avec une **chaîne** charge la police depuis Bunny Fonts (CDN externe) ; seules les valeurs de l'enum `Font` (dont `Font::Inter`) sont servies par l'application.
- **Tableau de bord actuel** : quatre compteurs (`templates/admin/dashboard.html.twig`). `ProductRepository::compterEnRupture()` compte les produits à stock 0 **actifs ou non** ; `compterActifsStockFaible(3)` compte les actifs à stock ≤ 3, **ruptures comprises** : la même pièce est comptée deux fois, et les deux définitions ne portent pas sur la même population.
- **Index de `customer_order`** : `status`, `(user_id, created_at)`, `payment_reference` unique. Colonne `paid_at` disponible.

## Décision

### 1. Deux Live Components, un seul service de lecture

- `App\Twig\Components\RechercheEnteteComponent` (`#[AsLiveComponent('RechercheEntete')]`) : propriété `q` modifiable, **sans** `url: true`. Il est rendu dans l'en-tête de toutes les pages et n'affiche que des suggestions.
- `App\Twig\Components\CatalogueProduitsComponent` (`#[AsLiveComponent('CatalogueProduits')]`) : filtres, compteur, grille et pagination de `/catalogue` et `/catalogue/categorie/{slug}`.
- Tous deux délèguent à un service de lecture unique `App\Service\Catalogue\LectureCatalogue`. Celui-ci reçoit un objet valeur `App\Dto\CritereCatalogue` (`final readonly` : catégorie, `q`, tri, `enStock`, prix minimum et maximum en centimes `?int`, page), qu'on construit soit depuis `CatalogueQuery` (contrôleur, chemin sans JavaScript), soit depuis les propriétés du composant. `ProductRepository::paginerActifs()` reçoit ce critère au lieu de huit paramètres positionnels.
- **Pourquoi deux composants :** leurs cycles de vie diffèrent. Le premier est présent sur toutes les pages, est rendu à chaque frappe (après le délai d'attente) et ne doit jamais rendre la grille. Le second est lourd (9 cartes, chacune avec son `AddToCartButton`). Un seul composant partagé obligerait à rendre la grille à chaque frappe dans l'en-tête, ou à multiplier les drapeaux d'affichage.
- Les contrôleurs `CatalogueController::liste()` et `parCategorie()` gardent `#[MapQueryString] CatalogueQuery`, donc le 404 sur une URL falsifiée, et passent le critère validé au `mount()` du composant. Le rendu initial reste un rendu serveur complet : la page fonctionne sans JavaScript.

### 2. Stratégie de recherche MariaDB

- `LIKE` à paramètres liés, comme aujourd'hui. L'insensibilité aux accents et à la casse vient de la collation `utf8mb4_uca1400_ai_ci`. **Pas de colonne normalisée, pas d'index `FULLTEXT`, pas de migration.**
- Un **test garde-fou** lit `information_schema.COLUMNS` et exige une collation `%_ai_ci` sur `product.name`, `product.description` et `category.name`. La collation dépend du serveur (CI, futur VPS) : le test protège contre un serveur configuré autrement.
- Suggestions : **2 caractères au moins** (après `trim`). Recherche sur `p.name` et `c.name` seulement (la description produit trop de bruit pour une liste courte). **6 produits** au plus, en une requête avec jointure sur la catégorie (`addSelect('c')`), classés d'abord par préfixe (`CASE WHEN p.name LIKE :debut THEN 0 ELSE 1 END`), puis par nom. **3 catégories** au plus, ayant un produit actif, en une seconde requête. Les produits inactifs ne sont jamais exposés (`creerQueryBuilderActifs()`).
- La recherche complète (page de résultats) garde `name` OU `description`, avec un ET entre les mots.
- **Tolérance aux fautes (lot facultatif)** : seulement si la recherche ne renvoie **aucun** résultat. Un service `App\Service\Catalogue\CorrecteurRecherche` compare chaque mot saisi (normalisé : `\Transliterator` NFD, marques retirées, minuscules) à un vocabulaire tiré des noms de produits actifs et de catégories. Il retient une distance de Levenshtein ≤ 1, ou ≤ 2 pour les mots d'au moins 7 lettres. Le vocabulaire est mis en cache (`cache.app`, durée de vie de 10 min) et la requête corrigée est relancée une seule fois. L'interface l'annonce : « Résultats pour « céramique » (recherche corrigée depuis « ceramiqe ») ». Pas de `SOUNDEX` (algorithme pensé pour l'anglais).
- **Limiteur dédié** `suggestions` (120 requêtes/min/IP, fenêtre glissante, `CleLimiteur::depuisIp()`), consommé dans le composant seulement quand `q` compte au moins 2 caractères. Au-delà, le composant affiche « Trop de recherches, patientez quelques secondes. » et n'exécute **aucune requête SQL**. La page de résultats garde le limiteur `recherche`.

### 3. URL et historique du catalogue

- Les filtres (`q`, `tri`, `enStock`, `prixMin`, `prixMax`, `page`) sont des `LiveProp` avec `url: true`. L'URL reflète toujours l'état : un rechargement ou un lien partagé redonne le même résultat.
- **Mécanisme natif retenu : `replaceState`** (seul possible en 3.8.1). Changer un filtre ne crée pas d'entrée d'historique. « Précédent » depuis une fiche produit ramène au catalogue filtré : l'instantané Turbo et l'URL remplacée sont conservés, à vérifier en navigateur.
- **La catégorie n'est pas un filtre Live** : `/catalogue` et `/catalogue/categorie/{slug}` sont deux routes, et `mapPath` ne sait pas changer de route. Les puces de collection restent des liens, donc des visites Turbo avec entrée d'historique ; les filtres en cours sont conservés dans le lien.
- Les liens de pagination ont un vrai `href` (repli sans JavaScript) et une action Live.
- Toute modification d'un filtre remet `page` à 1 (`onUpdated`).
- Les montants saisis restent des **chaînes** (`saisiePrixMin`, `saisiePrixMax`, modifiables, sans URL). Seule une valeur valide, convertie par `CatalogueQuery::convertirEnCentimes()` sans `float`, est copiée dans les propriétés liées à l'URL. Une saisie invalide affiche une erreur à côté du champ et n'est jamais écrite dans l'URL, pour qu'un rechargement ne donne jamais de 404.
- Une valeur de tri inconnue reçue par le composant revient à `TriCatalogue::Nouveautes` (`tryFrom`). Le composant ne lève jamais d'exception sur une saisie.

### 4. Bornes de prix

- `ProductRepository::bornesPrix(?Category): array{min: int, max: int}|null` : `MIN`/`MAX(price_in_cents)` sur les produits **actifs de la collection courante** (toutes collections sur `/catalogue`), **sans tenir compte des autres filtres** : les bornes restent stables pendant le filtrage. Une requête par rendu au plus.
- Affichage en euros entiers par division entière : `intdiv($min, 100)` et `intdiv($max + 99, 100)`. Données actuelles : de 6 € à 349 €. Les bornes servent de texte indicatif et sont annoncées par l'aide « De 6 € à 349 € dans cette collection ». **Le texte indicatif « 100000 » est supprimé.** Une saisie hors bornes n'est pas une erreur : un minimum supérieur au maximum en est une.

### 5. Filtres appliqués sans bouton (remplace ADR 0006 § 6)

- Le critère 3.2.2 vise les **changements de contexte** (nouvelle page, focus déplacé, nouvelle fenêtre). Mettre à jour une région de la page sans déplacer le focus n'en est pas un. Le compteur de résultats est annoncé par une région `aria-live="polite"`.
- Délai d'attente de 300 ms sur la recherche, et de 500 ms sur les prix, pour ne pas filtrer sur « 2 » quand on tape « 25 ».
- Repli sans JavaScript : le formulaire reste un `GET`, et le bouton « Appliquer » est rendu dans un `<noscript>`.

### 6. Back-office habillé par les mécanismes natifs d'EasyAdmin (remplace ADR 0005 décision 1, partie « thème »)

- `DashboardController::configureDashboard()` :
  - `setFaviconPath('/favicon.svg')` ;
  - titre avec le monogramme (le titre est rendu brut par EasyAdmin, donc **constante sans aucune donnée saisie**) ;
  - `setTheme(Theme::new()->primaryColor('#253D30', dark: '#C9A96E')->grays(GrayScale::OLIVE)->radius('sm')->font(Font::Inter))`. **Toujours l'enum `Font`, jamais une chaîne** (CDN).
- Feuille `assets/styles/admin.css`, importée par `assets/admin.js` (entrée `admin` existante, toujours sans Stimulus ni Turbo) : badges sémantiques, cartes du tableau de bord, graphiques.
- Aucun gabarit de `vendor/` modifié ni copié en entier. Seuls des gabarits de champ (`setTemplatePath`) et la page `admin/dashboard.html.twig` sont ajoutés ou modifiés.
- Le jade comme couleur principale en schéma clair (texte blanc dessus : ≈ 11,7:1, calculé) : l'or sur fond blanc (≈ 2,2:1) est interdit pour un texte.

### 7. Définitions du tableau de bord

| Indicateur | Définition |
| --- | --- |
| Ventes simulées | Somme de `total_in_cents` des commandes `paid` et `shipped`, datées par `paid_at`. Libellé « simulées » obligatoire (paiements `FAKE-`, `MANUEL-`, `DEMO-`). |
| Remboursées | Nombre et montant des commandes `refunded`, affichés à part. Exclues des ventes. |
| Exclues des ventes | `cart`, `pending_payment`, `cancelled`. |
| À expédier | Commandes `paid`. |
| En attente de paiement | Commandes `pending_payment`. |
| Ruptures | Produits **actifs** à stock 0. Les produits désactivés ne sont pas comptés : ils ne sont pas en vente. |
| Stock faible | Produits **actifs** avec `1 ≤ stock ≤ SEUIL_STOCK_FAIBLE` (3). **Ruptures exclues**, affichées dans leur propre indicateur. Le lien utilise le filtre numérique « entre 1 et 3 ». |
| Clients | Utilisateurs sans `ROLE_ADMIN` dans `roles`. |
| Répartition par catégorie | Produits actifs par catégorie, et ventes simulées par catégorie (lignes `order_item` rattachées à leur produit ; une ligne dont le produit a été supprimé est comptée dans « Produit supprimé »). |
| Évolution | Ventes simulées par jour sur les 30 derniers jours, jours sans vente à 0. |

- Six requêtes groupées au plus, dans des méthodes de lecture des dépôts (`indicateursStock()`, `syntheseParStatut()`, `ventesParJour()`, `ventesParCategorie()`, `dernieres(5)`, `compterClients()`), assemblées par `App\Service\Admin\TableauDeBordService` dans un DTO `readonly`. Aucune donnée inventée ; chaque bloc a son état vide.
- Graphiques en **SVG rendu côté serveur** : barres `<rect>` dont les hauteurs entières sont calculées en PHP (pas d'attribut `style`). Chaque graphique est accompagné d'un tableau de données équivalent (`<figure>`, `<figcaption>`, puis `<table>` dans un `<details>`). Pas de Chart.js.

### 8. Pages d'erreur

- Gabarits par code sur le socle autonome existant (`_page_erreur.html.twig` n'étend pas `base.html.twig` et ne touche ni à la base ni à la session) : `error403`, `error404`, `error429`, `error500`, `error.html.twig` en repli. Chaque page a une illustration SVG **originale** en ligne (≤ 4 Ko, `aria-hidden`, sans texte ni `data:`) et deux boutons, « Accueil » et « Catalogue ». Le debug n'est pas désactivé : aperçu en dev par `/_error/{code}`.
- Le 429 de la recherche passe du texte brut à la page `error429` (même statut, même `Retry-After`, sans détail interne).

## Conséquences

- **Aucune migration** pour tout le plan : recherche, filtres, bornes et tableau de bord reposent sur les colonnes et index existants. Un index `(is_active, price_in_cents)` ou `FULLTEXT` ne serait à rediscuter qu'au-delà de quelques milliers de produits (`EXPLAIN` à l'appui).
- `workflow:dump order_process` inchangé ; aucune transition, place ou garde ajoutée. Les actions de commande du back-office restent conditionnées par `CommandeAdminService::peutAppliquer()`.
- Deux nouvelles routes Live sous `/_components/` (préfixe existant de `config/routes/ux_live_component.yaml`), soumises au même pare-feu ; `auditeur-securite` les revoit.
- Le texte « Appliquer » disparaît de l'interface avec JavaScript ; les tests fonctionnels (sans JavaScript) continuent de soumettre le formulaire GET.
- Le comportement « Précédent » ne parcourt pas les états successifs des filtres : c'est une limite documentée, et un choix de l'utilisateur s'il veut davantage (voir Points ouverts).
- Les tests existants qui attendent un 429 en `text/plain` sur la recherche doivent être adaptés.

## Alternatives écartées

| Alternative | Raison du rejet |
| --- | --- |
| Un seul Live Component partagé recherche + catalogue | Rendu de la grille (9 cartes et leurs composants) à chaque frappe dans l'en-tête, ou drapeaux d'affichage qui en font deux composants déguisés. |
| Colonnes normalisées (`name_normalise`) | Migration et maintenance (écouteur Doctrine, reprise des données) pour un résultat déjà obtenu par la collation `_ai_ci`. |
| Index `FULLTEXT` InnoDB | Migration ; mots de moins de 3 lettres ignorés (`innodb_ft_min_token_size`), mots vides, pas de recherche d'infixe ; disproportionné pour 18 produits. |
| `SOUNDEX` / `SOUNDS LIKE` | Algorithme pensé pour l'anglais, peu pertinent en français ; faux positifs. |
| Moteur externe (Meilisearch, Elasticsearch) | Nouveau service Docker, synchronisation, surface d'attaque ; hors proportion. |
| `pushState` par un contrôleur Stimulus maison (écoute de `render:finished`, puis `Turbo.visit()` sur `popstate`) | Contourne le cycle Live/Turbo ; risque de double rendu et d'instantanés incohérents ; à n'envisager qu'à la demande explicite de l'utilisateur. |
| Catégorie comme propriété Live du composant | Deux routes distinctes, que `mapPath` ne peut pas relier ; le changement de collection est une vraie navigation (titre, bandeau, `h1`). |
| Bornes de prix recalculées selon les filtres actifs | Les bornes sautent à chaque filtre et le champ semble se « vider » ; incompréhensible. |
| `<input type="number">` pour les prix | Séparateur décimal dépendant de la langue du navigateur, flèches incrémentales inutiles ; le champ texte avec `inputmode="decimal"` est déjà validé côté serveur. |
| `Theme::font('Cormorant Garamond')` | Chargement depuis Bunny Fonts (CDN) : requête tierce, contraire à la règle « aucun CDN ». |
| Copier ou surcharger `layout.html.twig` d'EasyAdmin | Fragile aux mises à jour ; l'API `Theme` et `addCssFile()` suffisent. |
| Chart.js (`symfony/ux-chartjs`) | Charge Stimulus et une bibliothèque de ~200 Ko dans l'entrée `admin`, volontairement minimale (ADR 0005, décision 4) ; un SVG serveur suffit pour 3 graphiques. |
| Ruptures incluses dans le stock faible | Double comptage ; deux actions différentes (réassort urgent / à prévoir). |
| Chiffre d'affaires incluant les remboursées | Surévalue les ventes ; les remboursements sont affichés à part. |

## Points ouverts (choix de l'utilisateur)

- Historique : `replaceState` natif (retenu) ou une entrée d'historique par changement de filtre (alternative écartée ci-dessus, à rouvrir sur demande).
- Tolérance aux fautes : lot facultatif, à activer ou non.
- Schéma de couleurs par défaut du back-office : clair, sombre ou selon le système (proposé : selon le système).
- Seuil de stock faible : 3, à confirmer (ADR 0005, déjà ouvert).
- Limite du limiteur `suggestions` : 120/min/IP proposé.

## Écarts constatés dans le code (relecture du 2026-12-14)

La décision est appliquée. Les écarts ci-dessous sont ceux qui existent réellement ; ils ne sont pas corrigés par ce document.

| § | Décision | Code | Suite |
| --- | --- | --- | --- |
| 1 | Collection du composant : `categorieId` | `categorieSlug` (`#[LiveProp]` non modifiable, fixé au rendu). La catégorie reste hors des filtres Live, comme prévu. | Aucune : le nom réel est à retenir. |
| 1, 3 | Titre et `h1` suivent le catalogue | Le bandeau de collection (`catalogue/liste.html.twig`) est hors du composant : `h1` et `<title>` ne changent pas avec les filtres. Seuls le compteur (`aria-live`) et la liste suivent. La recherche garde un titre fixe. | À décider (voir Points ouverts). |
| 2 | Tolérance aux fautes (`CorrecteurRecherche`) | Non implémentée. Lot facultatif, non activé. | En attente de la décision de l'utilisateur. |
| 2, 3 | Limiteurs `recherche` et `suggestions` sur le catalogue Live | `suggestions` est consommé par `RechercheEnteteComponent` seulement. `recherche` ne s'applique qu'au GET de `/catalogue` (`CatalogueController::limiterRecherche()`). Les actions Live de `CatalogueProduitsComponent` n'en consomment **aucun**. | À trancher à l'audit du lot 17. |
| 6 | `admin.css` importée par `assets/admin.js` | Chargée par `Assets::addCssFile('styles/admin.css')` dans `DashboardController::configureAssets()`. Un import CSS depuis le JavaScript n'est pas géré par l'importmap. | Écart assumé. |
| 6 | Titre : monogramme | Logo SVG et texte « Sylphéa — Administration » (constante, rendue brute par EasyAdmin). | Écart assumé. |
| 6 | Déconnexion | Le menu utilisateur d'EasyAdmin n'a pas de lien de déconnexion (`disableLogoutLink()`, la route n'accepte que POST). Le menu de la boutique propose « Se déconnecter » (formulaire POST et jeton CSRF). | Écart assumé. |
| 7 | Six requêtes groupées au plus | Sept (`indicateursStock`, `syntheseParStatut`, `ventesParJour`, `compterActifsParCategorie`, `dernieres`, `aReapprovisionner`, `compterClients`). | Mettre à jour la décision si la limite compte. |
| 7 | Ventes simulées par catégorie (`ventesParCategorie()`) et ligne « Produit supprimé » | **Non implémentées.** Le graphique « Produits actifs par catégorie » compte les produits, pas les ventes. | Ouvert : à implémenter ou à retirer de la décision. |
| 7 | Évolution datée par `paid_at` | Datée par `COALESCE(paid_at, created_at)`. | Écart mineur, sans effet sur les commandes payées. |
| 8 | Une illustration SVG par code d'erreur, deux boutons « Accueil » et « Catalogue » | Une seule illustration (`_illustrations/flute_silencieuse.svg.twig`) pour tous les codes. Boutons « Retour à l'accueil » et « Découvrir le catalogue ». | Écart assumé. |

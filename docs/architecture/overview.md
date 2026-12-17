# Architecture applicative

Vue d'ensemble de la boutique « Sylphéa » (signature « L'art du souffle »), anciennement « Les Flûtes Magiques » (renommée le 2026-12-08), démonstrateur e-commerce, Symfony 7.4 LTS, PHP 8.5, MariaDB 11.4. Ce document décrit le code tel qu'il existe ; les décisions et leurs alternatives sont dans les ADR de [`decisions/`](decisions/), le schéma SQL dans [database-schema.md](database-schema.md), l'environnement Docker dans [docker-setup.md](../devops/docker-setup.md).

Périmètre fonctionnel : accueil avec collections, recherche prédictive dans l'en-tête, catalogue à filtres appliqués sans bouton, fiche produit avec instrument jouable, compte client obligatoire, panier de session, tunnel de commande, paiement **simulé** (banque factice), back-office EasyAdmin avec tableau de bord. Aucun achat réel, aucune passerelle externe (Stripe est prévu, derrière l'interface `PaymentGatewayInterface`).

## 1. Couches

Le code suit une séparation simple, sans bus de commandes ni couche « domaine » distincte de Doctrine.

| Couche | Emplacement | Rôle |
| --- | --- | --- |
| Présentation HTTP | `src/Controller/`, `src/Controller/Admin/` | Contrôleurs maigres : routage, `#[IsGranted]`, `#[MapRequestPayload]`, `#[MapQueryString]`, `#[MapEntity]`, redirections. |
| Présentation interactive | `src/Twig/Components/` (`#[AsLiveComponent]`), `templates/components/` | Composants Live : panier, ajout, recherche de l'en-tête, catalogue filtré. Pas de `fetch()` manuel. |
| Composants Twig | `templates/components/` (anonymes) | `CarteProduit`, `BandeauCollection` : gabarits réutilisés, sans classe PHP. |
| Services applicatifs | `src/Service/`, `src/Service/Catalogue/`, `src/Service/Admin/` | Logique métier et transactions : `CartService`, `CommandeService`, `PaiementService`, `InscriptionService`, `StockService`, `LectureCatalogue`, `CommandeAdminService`, `TableauDeBordService`. |
| Règles d'état | `src/Enum/OrderStatus.php`, `src/EventListener/Workflow/`, `src/EventSubscriber/` | Workflow `order_process`, gardes, effets de la transition `pay`. |
| Passerelle de paiement | `src/Payment/` | `PaymentGatewayInterface`, `FakePaymentGateway`. |
| Persistance | `src/Entity/`, `src/Repository/`, `migrations/` | Doctrine ORM 3.8 (DBAL 4.6), migrations uniquement. |
| Entrées / sorties | `src/Dto/`, `src/Dto/Admin/`, `src/Mail/`, `src/Security/Voter/`, `src/Exception/` | DTO `readonly` (dont `CritereCatalogue` et `PageCatalogue`), e-mail de confirmation, voter `CommandeVoter`, exceptions métier. |
| Administration | `src/Admin/Filter/`, `src/Controller/Admin/`, `templates/admin/` | Filtres EasyAdmin personnalisés, thème, badges, tableau de bord. |
| Console | `src/Command/` | `app:illustrations:regenerer` (données de démo). |
| Présentation Twig | `templates/`, `assets/` (AssetMapper, Stimulus, Turbo) | Zéro Node.js. |

Le namespace `App\` est enregistré en autowiring dans `config/services.yaml` (`resource: '../src/'`) ; `App\Payment\PaymentGatewayInterface` est aliasé sur `App\Payment\FakePaymentGateway`.

## 2. Entités

Cinq entités métier, toutes identifiées par un UUIDv7 généré dans le constructeur (type Doctrine `uuid`, `BINARY(16)`), plus l'Embeddable `PostalAddress`.

| Entité | Table | Rôle |
| --- | --- | --- |
| `Category` | `category` | Catégorie extensible (ajout dans EasyAdmin, sans migration). Slug figé à la création. |
| `Product` | `product` | Produit : prix TTC en centimes (`priceInCents`), `stock`, `active`, image par Vich (`imageFilename`). |
| `User` | `user` | Compte client (`ROLE_USER`, `ROLE_ADMIN` par la hiérarchie de rôles). |
| `Order` | `customer_order` | Commande : marking `status` (enum `OrderStatus`), adresse de livraison copiée (`PostalAddress`), total, `paymentReference`, `paidAt`. |
| `OrderItem` | `order_item` | Ligne **snapshot immuable** : nom, image, prix unitaire copiés au moment de l'achat. |
| `PostalAddress` | colonnes `shipping_*` | Embeddable immuable ; pays limité à la Belgique (`PaysLivraison::Belgique`). |

Détail des colonnes, index et suppressions : [database-schema.md](database-schema.md).

Règles transverses : montants en `int` (centimes), aucun `float` ; seul le nom de fichier de l'image est stocké ; `OrderItem.productName`, `productImage` et `unitPriceInCents` ne changent jamais après création.

## 3. Panier (Symfony UX Live)

- `App\Service\CartService` stocke dans la session (clé `panier`) uniquement des paires `[uuid du produit => quantité]`, via `RequestStack::getSession()`.
- `lignes()` relit les produits actifs en base (`trouverActifsParIds`), écarte les lignes périmées et ajuste les quantités au stock actuel ; les messages produits sont exposés par `avertissements()`. Quantité maximale par ligne : `CartService::QUANTITE_MAX_PAR_LIGNE` (10).
- Trois composants Live :
  - `CartLive` (`/panier`) : actions `incrementer`, `decrementer`, `retirer`, `vider` ; calcule le sous-total.
  - `AddToCartButton` : action `ajouter`, quantité modifiable (`#[LiveProp(writable: true)]`). Il affiche « Rupture de stock » à la place du bouton.
  - `CartCounter` : compteur du header, rendu dans le layout `base.html.twig` (bloc `nav_panier`).

## 4. Commande et workflow `order_process`

Configuration : `config/packages/workflow.yaml` (`state_machine`, marking store `method` sur `status`, places = cas de `App\Enum\OrderStatus`). Décision : [ADR 0002](decisions/0002-workflow-order-process-sur-enum.md).

Interdiction : aucun `setStatus()` hors marking store (`Order::setStatus()` est réservé au workflow, et un test garde-fou le vérifie).

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    pending_payment --> paid : pay
    paid --> shipped : ship
    cart --> cancelled : cancel
    pending_payment --> cancelled : cancel
    paid --> refunded : refund
    shipped --> refunded : refund
    cancelled --> [*]
    refunded --> [*]
```

| Transition | Déclenchée par | Gardes et effets |
| --- | --- | --- |
| `checkout` | `CommandeService::passer()` (POST `/commande`) | `CheckoutGuardListener` : refuse une commande sans ligne (`commande_vide`). |
| `pay` | `PaiementService::confirmer()` (banque factice « Succès », ou paiement manuel en back-office) | `PayGuardListener` : produit présent et stock suffisant (contrôle de lecture). Effets dans `CommandePayeeSubscriber` (voir §6). |
| `cancel` | `PaiementService::abandonner()` (banque factice « Abandon ») ; back-office | Aucun listener de garde dans `src/EventListener/Workflow/` (gardes présentes : `checkout` et `pay`). |
| `ship` | Back-office EasyAdmin (`CommandeAdminService`, confirmation puis POST) | Expédition simulée. |
| `refund` | Back-office | Pas de remise en stock automatique (décision de l'utilisateur). |

Les transitions administratives sont listées dans `CommandeAdminService::TRANSITIONS_AUTORISEES` (`ship`, `cancel`, `refund`) ; la route admin refuse tout autre nom. Chaque transition admin est journalisée (canal `admin`, §11).

Vérification du graphe : `docker compose exec php php bin/console workflow:dump order_process`.

## 5. Tunnel de commande

Décision : [ADR 0003](decisions/0003-tunnel-de-commande.md). Routes : `GET /commande` (récapitulatif, adresse), `POST /commande` (validation), `ROLE_USER`.

1. `CommandeService::preparer()` relit le panier en base et calcule une **empreinte** SHA-256 (uuid, quantité, prix unitaire). Panier vide : `PanierVideException` (redirection vers `/panier`).
2. À la validation, `CommandeService::passer()` vérifie l'empreinte (`hash_equals`). Si le panier a changé, réponse **409** avec le récapitulatif mis à jour. Un limiteur `commande` (10 par heure et par compte) s'applique à cette validation.
3. Dans **une transaction** (`wrapInTransaction`) : création de `Order` avec `PostalAddress`, `addItem()` pour chaque ligne (snapshot), transition `checkout` **avant** le `flush`, puis `persist`.
4. Le panier est vidé après la validation de la transaction.
5. Les erreurs de saisie (`ValidationCommande`, `#[MapRequestPayload]`) sont réaffichées en **422** par `CommandeInvalideListener`, limité à la route `app_commande_valider`.
6. Le contrôleur redirige en **303** vers le démarrage du paiement (`PaiementService::demarrer()`), donc vers la passerelle active.

Il n'y a pas de réservation de stock au checkout : le stock n'est contrôlé et décrémenté qu'au paiement.

L'indicateur d'étapes (`templates/_partiels/etapes_commande.html.twig`, quatre étapes : Panier, Livraison, Paiement, Confirmation, étape courante en `aria-current="step"`) est rendu par le panier, la commande, la banque factice et le détail d'une commande.

## 6. Paiement factice et passerelle

Décision : [ADR 0004](decisions/0004-paiement-factice-et-effets-de-pay.md).

- `PaymentGatewayInterface::demarrerPaiement(Order): string` renvoie l'URL de redirection. L'implémentation actuelle, `FakePaymentGateway`, renvoie la route `app_paiement_factice`. Une passerelle Stripe (composant Webhook) remplacera l'alias sans toucher aux contrôleurs.
- `PaiementController` (`POST /compte/commandes/{id}/paiement`, CSRF `paiement`) démarre le paiement. Le voter `COMMANDE_PAYER` n'autorise que le propriétaire d'une commande en `pending_payment` (404 sinon).
- `FakePaymentController` affiche la banque factice (`/paiement-factice/{id}`) avec trois actions POST protégées par CSRF `paiement_factice` :
  - **Succès** : `PaiementService::confirmer()` avec une référence `FAKE-…` générée par la passerelle ;
  - **Échec** : aucune transition, message flash, la commande reste en `pending_payment` (`signalerEchec()` journalise seulement) ;
  - **Abandon** : `PaiementService::abandonner()`, transition `cancel` sous verrou.
- Les routes de la banque factice répondent **404** si `app.paiement_factice_autorise` est faux (`PAIEMENT_FACTICE_AUTORISE`, `false` dans `.env`, `true` dans `.env.dev`) ou si la passerelle active n'est pas `FakePaymentGateway`.

`PaiementService::confirmer()` est le **seul** point d'entrée de la confirmation, quelle que soit la passerelle :

1. Transaction ouverte, puis `refresh()` de la commande avec verrou `PESSIMISTIC_WRITE` (sérialise double clic, rejeu, et conflit pay/cancel).
2. Idempotence : commande déjà `paid` avec la même référence → retour sans effet.
3. Statut différent de `pending_payment` → `PaiementImpossibleException`.
4. Blocages du workflow (`buildTransitionBlockerList('pay')`) → exception avec le message du premier blocage.
5. `Order::recordPayment($reference)` (référence unique en base, `paidAt`), puis `apply('pay')`.
6. `CommandePayeeSubscriber` sur `workflow.order_process.completed.pay`, dans la même transaction :
   - `decrementerStock` (priorité 10) : lignes triées par identifiant produit (ordre de verrouillage constant), décrément par `UPDATE … WHERE stock >= :quantite` ; un échec lève `StockInsuffisantException` et annule toute la transaction. Le contrôle est refait **sans** verrou applicatif : c'est l'UPDATE conditionnel qui empêche la survente ;
   - `envoyerConfirmation` (priorité -10) : `MailerInterface::send()` place l'email en file (§9).
7. Erreurs `StockInsuffisantException` et `RetryableException` (interblocage, délai de verrou) sont converties en `PaiementImpossibleException` après rollback.

Parcours complet (les flèches pleines sont des appels synchrones, les pointillées des traitements asynchrones) :

```mermaid
flowchart LR
    P["Panier (CartLive, session)"] -->|"GET /commande"| R["Récapitulatif + empreinte"]
    R -->|"POST /commande : CommandeService::passer"| PP["Commande pending_payment (checkout, snapshot)"]
    PP -->|"POST /compte/commandes/id/paiement"| G["FakePaymentGateway : redirection"]
    G --> B["Banque factice /paiement-factice/id"]
    B -->|"Échec : flash, reste pending_payment"| PP
    B -->|"Abandon : cancel"| X["cancelled"]
    B -->|"Succès : PaiementService::confirmer"| PD["paid (pay, stock décrémenté)"]
    PD -.->|"outbox Messenger, worker"| M["Mailpit"]
    PD -->|"back-office : ship"| SH["shipped"]
    SH -->|"back-office : refund"| RF["refunded"]
    PD -->|"back-office : refund"| RF
```

Le bouton « Marquer comme payée » du back-office appelle le même `PaiementService::confirmer()` avec une référence `MANUEL-…` (ADR 0005).

## 7. Back-office EasyAdmin

Décisions : [ADR 0005](decisions/0005-back-office-easyadmin.md) (accès, actions, garde-fous) et [ADR 0007](decisions/0007-refonte-ux-recherche-catalogue-live-back-office.md) §6 à §7 (thème, tableau de bord, filtres). EasyAdmin 5.10.

### 7.1 Accès et thème

- `DashboardController` sur `/admin` (`#[IsGranted('ROLE_ADMIN')]`, `access_control` sur `^/admin` avec `IS_AUTHENTICATED_FULLY`).
- Thème natif `Theme::new()` (`configureDashboard()`) : couleur principale jade `#253D30` en schéma clair, or `#C9A96E` en schéma sombre ; gris `GrayScale::OLIVE` ; rayon `sm` ; police `Font::Inter`, toujours l'enum (une chaîne chargerait Bunny Fonts, un CDN). Schéma de couleurs selon le système (`ColorScheme::AUTO`). Favicon `/favicon.svg`.
- Titre : logo SVG et « Sylphéa — Administration », constante sans donnée saisie (EasyAdmin rend le titre brut).
- Feuille `assets/styles/admin.css` ajoutée par `Assets::addCssFile()`, après le thème natif (ses jetons le surchargent) : badges, cartes et graphiques du tableau de bord. Entrée AssetMapper `admin` (`assets/admin.js`) : double envoi CSRF et aperçu local de l'image choisie. Ni Stimulus, ni Turbo.
- Menu : Tableau de bord ; Catalogue (Produits, Catégories) ; Ventes (Commandes) ; Clients (Utilisateurs) ; Boutique (retour au site). Le lien de déconnexion d'EasyAdmin est désactivé (`disableLogoutLink()`) : la déconnexion passe par la boutique (route en POST).

### 7.2 Tableau de bord

- `DashboardController::index()` appelle `TableauDeBordService::calculer()`, qui renvoie le DTO `readonly` `TableauDeBord`. Le gabarit `admin/dashboard.html.twig` n'affiche que ces données.
- Sept requêtes groupées au plus (`ProductRepository::indicateursStock()`, `OrderRepository::syntheseParStatut()`, `OrderRepository::ventesParJour()`, `ProductRepository::compterActifsParCategorie()`, `OrderRepository::dernieres(5)`, `ProductRepository::aReapprovisionner()`, `UserRepository::compterClients()`). Aucune entité hydratée. Chaque bloc a son état vide.
- Définitions (code) :

| Indicateur | Définition |
| --- | --- |
| Ventes simulées | Somme de `totalInCents` des commandes `paid` et `shipped`, **toutes dates confondues**. Libellé « simulées » : les paiements sont `FAKE-`, `MANUEL-` ou `DEMO-`. |
| Remboursées | Nombre et montant des commandes `refunded`, affichés à part, exclus des ventes. |
| À expédier, en attente de paiement | Commandes `paid`, commandes `pending_payment`. |
| Ruptures | Produits **actifs** à stock 0. Les produits désactivés ne sont pas comptés. |
| Stock faible | Produits **actifs** avec `1 ≤ stock ≤ 3` (`TableauDeBordService::SEUIL_STOCK_FAIBLE`). Ruptures exclues. |
| Clients | Utilisateurs dont `roles` ne contient pas `ROLE_ADMIN`. |
| Évolution | Ventes simulées par jour sur 30 jours (`JOURS_EVOLUTION`), jours sans vente à 0, datées par `COALESCE(paid_at, created_at)`. |
| À réapprovisionner | Dix produits actifs au plus, en rupture ou à stock faible, du plus bas stock au plus haut. |

- Graphiques en **SVG rendu côté serveur** (`templates/admin/_graphique_barres.svg.twig`, DTO `GraphiqueBarres`) : hauteurs calculées en PHP, aucun attribut `style`, aucun script. Trois graphiques : commandes par statut, produits actifs par catégorie, ventes par jour. Chacun est accompagné d'un tableau équivalent dans un `<details>`.
- Les liens des indicateurs ouvrent la liste filtrée correspondante (`filters[status]`, `filters[stock]`, `filters[active]`, `filters[roles]`).

### 7.3 Ressources

- **Produits** (`ProductCrudController`) :
  - recherche sur `name` et `description`, tous les termes ; jointure sur la catégorie en liste ; 30 lignes par page ;
  - filtres : catégorie, actif, niveau de stock (`NiveauStockFilter` : rupture, faible, disponible ; seuils du tableau de bord) et prix saisi en euros (`PrixEnEurosFilter`, conversion en centimes par lecture de chaîne, jamais de `float`) ;
  - stock saisi à la création seulement, puis par « Ajuster le stock » (`StockService`, delta relatif) ;
  - image Vich (`imageFile`, JPEG, PNG ou WebP, 2 Mo max), miniature `product_thumb` en liste et en fiche ;
  - **activation** : « Activer » et « Désactiver » en liste et en fiche, par la route `admin_product_activation` (`/{id}/activation/{etat}`). GET : page de confirmation sans effet ; POST avec jeton CSRF : bascule `active`, journal `admin`. Un produit désactivé disparaît du catalogue, de la recherche et des paniers, et sa fiche répond 404. Les commandes passées ne sont pas modifiées ;
  - suppression refusée (et masquée) pour un produit figurant dans une commande (`deleteEntity()`) ; suppression par lot désactivée.
- **Catégories** (`CategoryCrudController`) : ajout sans migration ; slug figé.
- **Commandes** (`OrderCrudController`) : lecture seule. Badge d'origine (`FAKE-`, `MANUEL-`, `DEMO-`), transitions `ship`, `cancel`, `refund` par page de confirmation (`CommandeAdminService`, verrou pessimiste), paiement manuel par `PaiementService::confirmer()`.
- **Utilisateurs** (`UserCrudController`) : sans mot de passe, ni création ni suppression ; rôles de soi-même non modifiables.

Les actions d'administration suivent le schéma « page de confirmation en GET sans effet, application en POST avec CSRF ». Chaque contrôleur admin porte `#[IsGranted('ROLE_ADMIN')]` (403 pour un non-admin).

Le statut n'est jamais éditable depuis un formulaire : il ne change que par le workflow.

## 8. Accueil, catalogue et recherche

### 8.1 Routes et contrôleur

- Routes publiques : `/` (`app_accueil`), `/catalogue` (`app_catalogue`), `/catalogue/categorie/{slug}` (`app_catalogue_categorie`), `/produit/{id}` (UUID, `app_produit`). Seuls les produits actifs sont affichés : `/produit/{id}` répond 404 pour un produit inactif (`#[MapEntity(expr: 'repository.trouverActifParId(id)')]`).
- `CatalogueController` :
  - `accueil()` : `CategoryRepository` (une entrée par catégorie ayant au moins un produit actif, avec son nombre de produits et l'image du plus récent) et `ProductRepository::derniersActifs(4)` ;
  - `liste()` et `parCategorie()` : `#[MapQueryString] CatalogueQuery`. Une valeur invalide (y compris un `tri` inconnu) donne 404. Une recherche textuelle (`q`) passe par le limiteur `recherche` (60 par minute et par IP) ; au-delà, 429 rendu par la page d'erreur `error429`.
- Pas de logique métier dans le contrôleur : il construit le critère (`CritereCatalogue::depuisRequete()`) et passe le rendu au gabarit.

### 8.2 Lecture du catalogue

- `App\Dto\CritereCatalogue` (`final readonly`) : collection (`?Category`), `q` (nettoyée, `null` si vide), `tri` (`TriCatalogue`), `enStock`, prix minimum et maximum en centimes (`?int`), `page`. Un critère incohérent (page < 1, prix hors bornes, minimum supérieur au maximum) lève une exception à la construction. Il est construit soit depuis `CatalogueQuery` (chemin sans JavaScript), soit depuis les propriétés du composant Live.
- `App\Service\Catalogue\LectureCatalogue` (service `final readonly`, seule porte d'entrée de lecture pour les contrôleurs et les composants) :
  - `paginer(CritereCatalogue, parPage): PageCatalogue` : `ProductRepository::paginerActifs()` (une requête de liste, catégorie jointe), numéros de page avec élision (`FenetrePagination`) ;
  - `bornesPrix(?Category)` : `MIN`/`MAX` des prix des produits actifs de la collection (toutes collections sur `/catalogue`), sans tenir compte des autres filtres ;
  - `suggestions(string)` : deux requêtes au plus, aucune sous 2 caractères (voir §8.3).
- `PageCatalogue` : `Paginator` des produits, page courante, nombre de pages, pages affichées.
- Tri (`App\Enum\TriCatalogue`, liste blanche, aucune chaîne utilisateur dans le DQL) :

| Valeur d'URL | Libellé | Ordre |
| --- | --- | --- |
| `nouveautes` (défaut) | Nouveautés | date de création décroissante |
| `prix-croissant` | Prix croissant | prix croissant |
| `prix-decroissant` | Prix décroissant | prix décroissant |
| `nom` | Nom (A → Z) | nom |

- Filtres : `q` (80 caractères au plus, recherche sur le nom **ou** la description, un `LIKE` par mot, joker échappé), `enStock`, `prixMin` et `prixMax` en euros (`CatalogueQuery::convertirEnCentimes()`, sans `float`, plafond 100 000 €), `page`. Les liens de pagination conservent les filtres.
- Pagination : 9 produits par page (`CatalogueProduitsComponent::PAR_PAGE`).
- Les tests de collation (`tests/Architecture/CollationRechercheTest.php`) exigent une collation `_ai_ci` sur `product.name`, `product.description` et `category.name` : la recherche est insensible à la casse et aux accents sans colonne normalisée ni index plein texte.

### 8.3 Recherche prédictive (composant `RechercheEntete`)

- `App\Twig\Components\RechercheEnteteComponent` (`#[AsLiveComponent('RechercheEntete')]`), rendu dans l'en-tête de toutes les pages (`base.html.twig`), dans le formulaire GET `role="search"` vers `/catalogue`. Sans JavaScript, le champ reste un formulaire classique.
- Propriétés : `q` modifiable par le client (`writable: true`, **sans** URL), `qInitial` (valeur préremplie par la page : tant que `q` n'a pas changé, aucune requête). Saisie bornée par `LectureCatalogue::normaliserSaisie()` (2 à 80 caractères après `trim`).
- Suggestions : 6 produits au plus (classés d'abord par préfixe du nom, puis par nom ; `addSelect` de la catégorie, pas de requête par ligne) et 3 collections au plus ayant un produit actif. Seuls les produits actifs ; `name` et `category.name` seulement, pas la description.
- Limiteur `suggestions` : 120 requêtes par minute et par IP (fenêtre glissante, `CleLimiteur::depuisIp()`). Il n'est consommé que lorsqu'une recherche a lieu. Au-delà, le composant affiche « Trop de recherches, patientez quelques secondes. » et n'exécute **aucune** requête SQL.
- Interactions : contrôleur Stimulus `recherche_controller.js` (motif combobox WAI-ARIA : flèches, Entrée, Échap ; le message d'état est annoncé en `aria-live`). Le bouton « Voir tous les résultats » soumet la page de résultats.

### 8.4 Catalogue filtré (composant `CatalogueProduits`)

- `App\Twig\Components\CatalogueProduitsComponent` (`#[AsLiveComponent('CatalogueProduits')]`), rendu par `catalogue/liste.html.twig` sur `/catalogue` et `/catalogue/categorie/{slug}`. Le rendu initial vient du contrôleur ; le composant prend le relais pour les changements de filtres.
- Propriétés :
  - `categorieSlug` (`#[LiveProp]`, non modifiable par le client) : la collection est celle de la route ;
  - `q`, `tri`, `enStock` (`writable`, `url: true`, `onUpdated` : retour à la page 1) ;
  - `prixMin`, `prixMax` (`url: true`, chaînes en euros valides ou vides, seules valeurs écrites dans l'URL) ;
  - `saisiePrixMin`, `saisiePrixMax` (`writable`, sans URL : saisies brutes, éventuellement invalides, avec message d'erreur à côté du champ) ;
  - `page` (`url: true`).
- Actions : `retirer(filtre)` (puces), `reinitialiser()`, `changerPage(page)`. `#[PreReRender] normaliser()` revalide tout ce qui vient du client avant chaque rendu : tri inconnu ou prix invalide remis à une valeur sûre, avec un avertissement ; une fourchette inversée est ignorée. Aucune exception n'est levée sur une saisie.
- Délais : 300 ms sur la recherche, 500 ms sur les prix (`data-model="debounce(…)"`).
- URL : `replaceState` (seul mécanisme de Live 3.8.1 : pas d'entrée d'historique par filtre). Un rechargement ou un lien partagé redonne le même résultat.
- Affichage : compteur en `aria-live="polite"`, puces des filtres actifs, état vide avec conseils, pagination en vrais liens (repli sans JavaScript). Sans JavaScript, le formulaire reste un `GET` et le bouton « Appliquer » n'apparaît que dans `<noscript>`.
- Sur mobile, `depliant_controller.js` ouvre et ferme le panneau des filtres.
- La collection n'est pas un filtre Live : les puces de collection sont des liens (visites Turbo). Le bandeau (titre, description, fil d'Ariane) est rendu par la page, hors du composant.

### 8.5 Composants Twig et bandeau

- `templates/components/CarteProduit.html.twig` : carte commune à l'accueil, au catalogue et aux suggestions de la fiche. Le lien du titre couvre la carte ; le bouton d'ajout (`AddToCartButton`) en est un frère, jamais un descendant. Une seule image est prioritaire (`fetchpriority="high"`) ; les autres sont en `loading="lazy"`.
- `templates/components/BandeauCollection.html.twig` : en-tête de la page (surtitre, `h1`, description, compteur, fil d'Ariane, mosaïque d'images ou ornement). Un seul `h1` par page.
- Images : `VichUploaderBundle`, mapping `products` (`public/uploads/products/`, namer `SmartUniqueNamer`). `delete_on_update` et `delete_on_remove` sont à `false` : l'image d'un snapshot de commande reste disponible. Les illustrations de démo sont écrites en WebP par `IllustrationInstrumentGenerator` (version courante `v5`, nom de fichier dérivé du nom du produit et de la version : `IllustrationInstrumentGenerator::nomFichier()`).
- Miniatures : `LiipImagineBundle` avec le pilote `gd` (`config/packages/liip_imagine.yaml`) : `product_thumb` (300×300), `product_medium` (600×600, qualité 80) et `product_large` (800×800). Les gabarits passent par le filtre Twig `miniature_produit` (`src/Twig/ImageProduitExtension.php`), qui accepte un nom de fichier nu ; ne pas appeler `imagine_filter` directement.
- Srcset : cartes (`product_thumb` 300w, `product_medium` 600w, avec `sizes` selon la largeur) ; fiche (`product_large` 800w, `product_medium` 600w).
- Nginx sert `/uploads/products/` directement (cache 7 jours).

## 9. Messagerie : outbox Doctrine et worker

- `framework.messenger` : transport `async` en `doctrine://default?auto_setup=0` (table `messenger_messages`, créée par la migration `Version20261202091239`), routage `SendEmailMessage` vers `async`. Retry : 3 tentatives, multiplicateur 2 ; échecs dans le transport `failed` (table `messenger_messages`, `queue_name=failed`).
- Parce que le transport partage la connexion Doctrine, l'email de confirmation est **inscrit dans la même transaction** que la décrémentation du stock et la transition `pay` : un rollback n'envoie rien.
- Le service `worker` de `compose.yaml` consomme la file : `php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M`. Il redémarre toutes les heures (`restart: unless-stopped`).
- L'email (`App\Mail\ConfirmationCommandeEmail`, gabarits `emails/confirmation_commande.{html,txt}.twig`, expéditeur `app.email_expediteur`) part vers `mailer:1025` et s'affiche dans Mailpit (`http://localhost:8025`). Il reprend la charte de la boutique.
- Environnement de test : `MAILER_DSN=null://null`.

## 10. Sécurité

- **Authentification** (`config/packages/security.yaml`, firewall `main`) : `form_login` sur `/connexion` avec CSRF, déconnexion en POST avec CSRF, `remember_me` (14 jours, cookie `httponly`, `samesite: lax`), `login_throttling` (5 échecs par 15 minutes). Un listener (`ConnexionTempsConstantListener`) hache aussi pour un email inconnu afin de limiter l'oracle temporel.
- **Hachage** : `auto` (`PasswordAuthenticatedUserInterface`). Mot de passe d'au moins 12 caractères et contrôle `PasswordStrength` (niveau MEDIUM) à l'inscription.
- **Contrôle d'accès** (`access_control`, première règle qui matche) : `^/admin` (`ROLE_ADMIN` + authentification complète), `^/compte`, `^/commande`, `^/paiement-factice` (`ROLE_USER`). Chaque contrôleur admin porte aussi `#[IsGranted('ROLE_ADMIN')]`.
- **Routes Live** : préfixe `/_components` (`config/routes/ux_live_component.yaml`), soumises au même pare-feu. Les composants n'exposent que des propriétés bornées (§8.3, §8.4).
- **Autorisations fines** : `CommandeVoter` (`COMMANDE_VOIR` pour le propriétaire, `COMMANDE_PAYER` pour le propriétaire d'une commande en attente). Un accès refusé renvoie **404**, pour ne pas révéler l'existence d'une commande d'autrui.
- **CSRF** : jetons à identifiants fixes (`submit`, `authenticate`, `logout`, `commande`, `paiement`, `paiement_factice`) en mode `stateless_token_ids`.
- **Limiteurs** (`config/packages/framework.yaml`, fenêtres glissantes ; clé IP par `CleLimiteur::depuisIp()` : IPv4 exacte, IPv6 par préfixe /64) :

| Limiteur | Limite | Consommé par |
| --- | --- | --- |
| `inscription` | 5 par heure | création de compte (`InscriptionService`) |
| `inscription_invalide` | 20 par heure | formulaire d'inscription rejeté |
| `commande` | 10 par heure et par compte | validation de commande (`CommandeService`) |
| `recherche` | 60 par minute | page de résultats `/catalogue?q=` (429, `error429`) |
| `suggestions` | 120 par minute | suggestions de l'en-tête (composant `RechercheEntete`) |

  Les actions Live de `CatalogueProduits` ne consomment aucun limiteur (voir Points ouverts).
- **En-têtes Nginx** : `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, CSP limitée à `frame-ancestors 'none'`. HSTS absent en dev (HTTP) ; le gabarit de production (`docker/nginx/prod.conf`) l'ajoute.
- **Production** (`when@prod`, `config/packages/framework.yaml`) : cookie de session `secure`, `trusted_hosts` lu dans `TRUSTED_HOSTS` (expression ancrée), proxys de confiance par `SYMFONY_TRUSTED_PROXIES` (IP exacte du proxy). Procédure : `bin/verifier-prod.sh`, CI : [github-actions.md](../devops/github-actions.md).
- **Secrets** : `APP_SECRET` est dans `.env.dev` (valeur de dev, à remplacer hors dev). Aucun secret de production n'est versionné.

## 11. Journaux

Canaux Monolog (`config/packages/monolog.yaml`) :

| Canal | Contenu | Où |
| --- | --- | --- |
| `main` (dev) | Requêtes, erreurs, workflow | `var/log/dev.log` (canal `doctrine` exclu : le worker interrogeait la base chaque seconde) |
| `console` (dev) | Sortie des commandes | Console |
| `admin` | Audit du back-office : transitions, paiement manuel, ajustement de stock, activation des produits, modification des rôles d'un utilisateur (`monolog.logger.admin`, injecté dans `CommandeAdminService`, `StockService`, `ProductCrudController`, `UserCrudController`) | dev : `main` ; prod : `php://stderr` en JSON, niveau `info`, hors du tampon d'erreurs |
| `deprecation` | Dépréciations | prod : `php://stderr` |
| `main` (prod) | Erreurs seulement (`fingers_crossed`, tampon de 50 messages) | `php://stderr` en JSON |

Le canal `admin` enregistre l'identifiant de l'administrateur et de l'objet concerné, ainsi que les statuts avant et après pour les commandes (`CommandeAdminService::journaliser()`).

## 12. Front-end et identité visuelle

Direction artistique : [ADR 0006](decisions/0006-identite-visuelle-sylphea.md) (remplace la direction néon du 2026-12-02). Refonte UX : [ADR 0007](decisions/0007-refonte-ux-recherche-catalogue-live-back-office.md).

- **Marque** : `app.nom_boutique` (« Sylphéa », `config/services.yaml`) est exposé en global Twig `nom_boutique` ; `app.signature_boutique` (« L'art du souffle ») en global `signature_boutique` (`config/packages/twig.yaml`). L'accroche « Chaque souffle raconte une histoire » est écrite dans `accueil/index.html.twig`.
- **Feuilles de style** : importées dans `assets/app.js`, dans l'ordre `styles/jetons.css` (variables : couleurs sémantiques, échelle typographique, espacements, rayons, ombres, durées), `base.css`, `composants.css`, `pages.css`, `animations.css`. `styles/admin.css` ne concerne que le back-office (§7.1).
- **Polices** : Cormorant Garamond (titres) et Inter (texte), fichiers variables dans `assets/fonts/`, déclarés par `@font-face` dans `jetons.css` et préchargés dans `templates/base.html.twig`. Aucune requête externe.
- **Gabarits de page** : `accueil/index.html.twig`, `catalogue/liste.html.twig`, `catalogue/detail.html.twig`, `catalogue/_instrument.html.twig` (panneau « Essayez l'instrument »), `panier/`, `commande/`, `compte/`, `paiement/factice.html.twig`, `securite/`.
- **Composants** (`templates/components/`) : `RechercheEntete`, `CatalogueProduits`, `CartLive`, `AddToCartButton`, `CartCounter` (Live) ; `CarteProduit`, `BandeauCollection` (Twig anonymes).
- **En-tête et pied** (`base.html.twig`) : marque, recherche, navigation principale (Accueil, Catalogue, une entrée par collection, Guide), menu utilisateur, compteur de panier, bouton « Son », puis pied de page commun (présentation, liens de la boutique). Le menu utilisateur (`_partiels/menu_utilisateur.html.twig`, contrôleur `menu-compte_controller.js`) affiche « Bonjour, <prénom> » ou « Mon espace » ; il propose Mon compte, Mes commandes, Administration (`ROLE_ADMIN`), et « Se déconnecter » (formulaire POST et jeton CSRF). Connecté : ces entrées ; anonyme : Se connecter, Créer un compte.
- **Logo et ornements** : `_partiels/logo.html.twig`, `_ornements/*.svg.twig`, illustrations `_illustrations/*.svg.twig`. Favicon : `public/favicon.svg`.
- **JavaScript** (contrôleurs Stimulus dans `assets/controllers/`) :
  - navigation : `menu_controller.js` (menu mobile), `menu-compte_controller.js` (menu utilisateur), `depliant_controller.js` (panneau des filtres sur mobile) ;
  - recherche et catalogue : `recherche_controller.js` (combobox de l'en-tête) ;
  - produit : `son_controller.js` (flûte de la carte jouée au survol ou au focus), `son-interrupteur_controller.js`, `instrument_controller.js`, `pop_controller.js` (badge du panier) ;
  - formulaires : `csrf-protection_controller.js`, `soumission_controller.js`, `mot-de-passe_controller.js`, `visibilite-mot-de-passe_controller.js` ;
  - `assets/lib/attente_requetes_live.js` : écouteurs posés avant Stimulus (évite un panier affiché vide au premier ajout d'un visiteur) ; `entropie_mot_de_passe.js` ; `flute_synth.js` (synthèse sonore).
- **Son** : coupé par défaut ; `flute_synth.js` ne l'active que si `localStorage` contient `'1'`.
- **Mouvement** : `assets/styles/animations.css` désactive les animations sous `prefers-reduced-motion: reduce`.

## 13. Pages d'erreur

- Gabarits dans `templates/bundles/TwigBundle/Exception/` : `error403.html.twig`, `error404.html.twig`, `error429.html.twig`, `error500.html.twig`, et `error.html.twig` en repli pour les autres codes.
- Socle commun `_page_erreur.html.twig` : **autonome**, il n'étend pas `base.html.twig` et ne touche ni à la base, ni à la session, ni au panier. Il charge les feuilles de style et les polices, et propose deux liens statiques (« Retour à l'accueil », « Découvrir le catalogue »). Aucun script ni style en ligne.
- Une seule illustration SVG (`_illustrations/flute_silencieuse.svg.twig`) pour tous les codes.
- `robots` `noindex` sur les pages d'erreur.
- Le 429 de la recherche rend `error429` avec le même statut et le même `Retry-After`, sans détail interne.
- Aperçu en développement : `/_error/{code}` (`config/routes/framework.yaml`, préfixe `/_error`).

## 14. Points ouverts

- **Catalogue Live sans limiteur** : les actions de `CatalogueProduits` ne consomment aucun limiteur. Un plafond par IP (ou une réutilisation de `recherche` pour les champs `q`) reste à décider.
- **Titre et `h1` du catalogue** : ils ne suivent pas les filtres (bandeau hors du composant). Décision à prendre.
- **Ventes par catégorie** : le tableau de bord n'affiche pas les ventes simulées par catégorie ni la ligne « Produit supprimé » prévues par l'ADR 0007 (§7). Le graphique par catégorie compte les produits actifs.
- **Tolérance aux fautes** (`CorrecteurRecherche`) : non implémentée, lot facultatif.
- **Textes de l'accueil** (« L'art du souffle » : « Choisies une à une », « Bois, terre et céramique », « Écoutez avant de choisir ») : fictifs, à valider par le propriétaire de la boutique.
- **Expiration des commandes abandonnées** en `pending_payment` : hors périmètre à ce jour.
- **Traductions** (anglais, allemand, néerlandais) : prévues, non mises en œuvre. Les libellés d'état passent par le traducteur (`order.status.*`) ; la signature, l'accroche et les textes des gabarits sont encore en français.
- **Conditions générales de vente** : pas de page à ce jour (case à définir au tunnel de commande).
- **Préproduction** : déploiement sur VPS à décider (`docs/devops/vps-preprod.md` non rédigé). Propositions d'évolution en attente de validation : [propositions-evolution.md](propositions-evolution.md).

# 0005 — Back-office EasyAdmin : CRUD, stock par ajustement relatif, transitions de commande

- **Date :** 2026-12-07
- **Statut :** accepté (conception ; implémentation à l'étape 11 par `admin-crud` et `dev-symfony`, tests par `testeur`)
- **S'appuie sur :** [ADR 0001](0001-modele-de-donnees.md) (modèle, `SET NULL`, slug figé), [ADR 0002](0002-workflow-order-process-sur-enum.md) (statut jamais éditable), [ADR 0003](0003-tunnel-de-commande.md) (adresse en lecture seule), [ADR 0004](0004-paiement-factice-et-effets-de-pay.md) (anti-survente, `PaiementService::confirmer()`)

## Contexte

L'étape 11 de `PLAN.md` demande un back-office réservé à `ROLE_ADMIN` : tableau de bord, CRUD `Product` (image via Vich), `Category`, `User`, et `Order` en lecture seule avec des actions de transition. Contraintes héritées : statut modifié par le workflow seulement, montants en centimes, snapshot `OrderItem` immuable, adresse et données de paiement en lecture seule, aucune survente.

Constats techniques (sources installées : EasyAdmin 5.10.4, VichUploader 3.0, Symfony 7.4) :

- `config/routes/easyadmin.yaml` (chargeur `easyadmin.routes`, URL lisibles) et `access_control ^/admin → ROLE_ADMIN` existent ; aucun `DashboardController`.
- `config/routes/test_admin.yaml` charge, en environnement de test seulement, `tests/Support/AdminFactice.php` (route `/admin/test`) : **reliquat de l'étape 7**, utilisé par `SecuriteControllerTest` pour vérifier l'`access_control` en l'absence de vraie page `/admin`.
- Les formulaires Symfony utilisent le jeton CSRF **sans état** `submit` (`SameOriginCsrfTokenManager`). Ce gestionnaire **mémorise en session la stratégie utilisée** : une fois qu'un formulaire de la boutique (connexion comprise) a été validé avec le double envoi cookie/champ produit par `assets/controllers/csrf_protection_controller.js`, toute soumission ultérieure **sans** ce double envoi est refusée (« double-submit info was used in a previous request but is now missing »). Les pages EasyAdmin ne chargent pas `app.js` : sans correctif, les formulaires *new/edit* d'EasyAdmin échoueraient dans un vrai navigateur après connexion (les tests fonctionnels, sans JavaScript, ne le verraient pas).
- `Action::renderAsForm()` d'EasyAdmin envoie un `POST` **sans aucun jeton** CSRF ; les jetons natifs d'EasyAdmin (`ea-delete-…`, `ea-batch-action-…`, interrupteurs booléens) sont des jetons de session et fonctionnent tels quels.
- La route `app_deconnexion` n'accepte que `POST` ; le lien de déconnexion du menu utilisateur d'EasyAdmin est un `GET` (réponse 405).
- `batchDelete` d'EasyAdmin appelle `deleteEntity()` entité par entité ; une action masquée par `displayIf()` reste appelable par sa route.
- `ProductRepository::decrementerStock()` est une requête DQL de masse : elle **n'incrémente pas** une éventuelle colonne `#[ORM\Version]`.
- `product.stock` est `INT UNSIGNED` : sous MariaDB, `stock + :delta` avec un résultat négatif lève une erreur 1690 (y compris dans un `WHERE`).
- `MoneyType` (utilisé par `MoneyField`) renvoie un `float` sauf avec l'option `input: 'integer'`.

## Décisions

### Socle

1. **`App\Controller\Admin\DashboardController`** — `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]` et `#[IsGranted('ROLE_ADMIN')]` (défense en profondeur en plus de l'`access_control`). Titre « Les Flûtes Magiques — Administration » (devenu Sylphéa — Administration). Thème EasyAdmin standard (pas d'habillage néon). Page d'accueil : quatre compteurs (commandes payées à expédier, en attente de paiement, produits en rupture `stock = 0`, produits actifs à stock faible `stock <= 3`) et liens vers les listes filtrées. Menu : Catalogue (Produits, Catégories), Ventes (Commandes), Clients (Utilisateurs), « Retour à la boutique ».
2. **Chaque CRUD controller** porte aussi `#[IsGranted('ROLE_ADMIN')]` et déclare explicitement ses `setSearchFields()` (jamais l'identifiant UUID binaire).
3. **Déconnexion** — le lien de déconnexion d'EasyAdmin est désactivé dans `configureUserMenu()` ; on se déconnecte depuis la boutique (formulaire `POST` existant). La route `app_deconnexion` reste `POST` seulement.
4. **CSRF** — entrée AssetMapper dédiée `admin` (`assets/admin.js`, déclarée `entrypoint` dans `importmap.php`) qui importe **uniquement** `./controllers/csrf_protection_controller.js` (ni Stimulus, ni Turbo, ni styles de la boutique) ; chargée par `configureAssets()->addAssetMapperEntry('admin')`. Tous les formulaires du back-office (natifs EasyAdmin et pages personnalisées) sont des **formulaires Symfony** protégés par le jeton `submit` ; aucune action modifiante n'est un `GET` ni un `renderAsForm()` nu. `csrf.yaml` est inchangé.
5. **Lien « Administration »** dans `templates/base.html.twig`, affiché si `is_granted('ROLE_ADMIN')` (le commentaire en attente est remplacé).
6. **Reliquat** — `config/routes/test_admin.yaml` et `tests/Support/AdminFactice.php` sont supprimés ; `SecuriteControllerTest` vise désormais `/admin` (le vrai tableau de bord).

### Codes de réponse

7. Anonyme → redirection vers `/connexion` ; utilisateur sans `ROLE_ADMIN` → **403** (contrairement au front, l'existence du back-office n'est pas un secret) ; identifiant inconnu → **404** ; action désactivée sur un CRUD (ex. édition d'une commande) → refus d'EasyAdmin (`ForbiddenActionException`, 403) ; nom de transition hors liste → **404** (exigence de route) ; transition impossible depuis l'état courant → **303** vers la fiche avec message flash, sans effet.

### Catalogue

8. **`CategoryCrudController`** — champs `name`, `slug` (saisissable à la création seulement, vide = calculé par `CategorySlugListener` ; désactivé en édition, conformément au slug figé de l'ADR 0001), `description`, nombre de produits en liste. **Suppression d'une catégorie non vide refusée** : action masquée (`displayIf`) **et** contrôle serveur dans `deleteEntity()` (message flash au lieu de l'erreur SQL `RESTRICT`) ; suppression par lot désactivée.
9. **`ProductCrudController`** :
   - `priceInCents` en `MoneyField` (`EUR`, `storedAsCents`) avec `setFormTypeOption('input', 'integer')` : saisie « 19,99 » → `1999`, jamais de `float` dans l'entité.
   - Image : champ `imageFile` en `VichImageType` (`allow_delete: false`, `download_uri: false`) sur les formulaires, validé par l'`Assert\Image` existant (JPEG, PNG, WebP, 2 Mo) ; miniature `product_thumb` (LiipImagine) en liste et détail. **Jamais l'`ImageField` d'EasyAdmin en formulaire** (il contournerait Vich et la validation).
   - **Stock** : saisi **à la création seulement** (`onlyWhenCreating`, `PositiveOrZero`), affiché en lecture seule ailleurs, **absent du formulaire d'édition**. Toute modification ultérieure passe par l'action « Ajuster le stock » (décisions 10 et 11).
   - **Suppression** autorisée seulement pour un produit **jamais commandé** (`OrderItemRepository::existePourProduit()`), sinon action masquée **et** refus serveur dans `deleteEntity()` avec le message « Ce produit figure dans des commandes : désactivez-le plutôt » ; suppression par lot désactivée. Le `SET NULL` de l'ADR 0001 reste en base comme filet de sécurité. Le fichier image n'est jamais supprimé (`delete_on_remove: false`).
10. **Ajustement relatif du stock (retenu) plutôt qu'un verrou optimiste** — page `GET|POST /admin/product/{entityId}/ajuster-stock` (`#[AdminRoute]`), formulaire `AjustementStockType` : `delta` entier non nul dans `[-10 000 ; 10 000]`, `motif` facultatif (255 caractères). Le contrôleur délègue à `App\Service\Admin\StockService::ajuster(Product, int $delta, string $motif): int` :
    - `delta > 0` → `ProductRepository::augmenterStock(Uuid, int $quantite)` : `UPDATE product SET stock = stock + :q WHERE id = :id` ;
    - `delta < 0` → la requête existante `decrementerStock(Uuid, int $quantite)` (`… WHERE stock >= :q`) avec `$quantite = -$delta` ; 0 ligne → `StockInsuffisantException` → message flash, rien n'est modifié ;
    - **jamais d'arithmétique négative sur la colonne `UNSIGNED`**, jamais de `setStock()` après lecture ;
    - le service relit la valeur (`refresh`), journalise (`LoggerInterface` : produit, delta, motif, identifiant de l'administrateur, nouveau stock) et renvoie le nouveau stock, affiché dans le message flash.
11. **Pourquoi pas `#[ORM\Version]`** — la décrémentation de `CommandePayeeSubscriber` est un `UPDATE` DQL de masse qui n'incrémente pas la version : le verrou ne détecterait **pas** la vente concurrente qu'il est censé protéger, sauf à modifier aussi la requête anti-survente. Il ajouterait une migration, un champ caché de version dans le formulaire EasyAdmin, et ferait échouer **toute** édition (nom, prix, description) dès qu'une vente intervient entre l'ouverture et l'envoi du formulaire. L'ajustement relatif est commutatif avec les ventes : aucune mise à jour perdue, sans migration. Comme le stock n'est plus dans le formulaire d'édition, le jeu de modifications Doctrine d'une édition ne contient jamais `stock`.

### Utilisateurs

12. **`UserCrudController`** — liste et fiche (email, prénom, nom, rôles, date d'inscription, nombre de commandes) ; édition de `firstName`, `lastName` et `roles` seulement. `email` en lecture seule (identifiant de connexion). `roles` : `ChoiceField` multiple, choix unique « Administrateur » → `ROLE_ADMIN` (`ROLE_USER` est implicite, jamais stocké). **Aucun champ mot de passe** (ni affiché, ni saisi, ni hash) ; actions *new*, *delete* et suppression par lot désactivées (inscription par la boutique, comptes d'administration par les fixtures ou la console ; `Order.user` est en `RESTRICT`). **Un administrateur ne peut pas modifier ses propres rôles** : le champ `roles` est `disabled` quand l'utilisateur édité est l'utilisateur connecté (comparaison des UUID) — un champ désactivé ignore côté serveur toute valeur envoyée, ce qui empêche de se retirer l'accès.

### Commandes

13. **`OrderCrudController` en lecture seule** — actions *new*, *edit*, *delete* et suppression par lot désactivées : **aucune suppression de commande**. Liste triée par `createdAt` décroissant ; recherche sur `customerEmail` et `paymentReference` ; filtres `status` (cas de `OrderStatus`, libellés traduits par `TranslatableInterface`), `createdAt`, `paymentReference` (`TextFilter`, « commence par »). Fiche : client (lien vers l'utilisateur), email copié, adresse (gabarit de champ, `nom_pays`), lignes **snapshot** (`productName`, image via `url_image_snapshot`, `unitPriceInCents`, quantité, total de ligne, filtre `prix`), total, `paymentReference`, `paidAt`, dates. **`status`, `paymentReference`, `paidAt`, adresse et lignes ne sont jamais des champs de formulaire.**
14. **Origine du paiement** — `App\Enum\OriginePaiement` (sans persistance) avec `depuisReference(?string): ?self` : `FAKE-` → *Simulé*, `MANUEL-` → *Manuel*, `DEMO-` → *Démo*, autre → *Passerelle*. Badge visible en liste et en fiche ; le badge *Simulé* est en couleur d'avertissement avec l'infobulle « Paiement simulé : aucun encaissement réel ». La page de confirmation d'expédition rappelle cet avertissement pour une commande `FAKE-`.
15. **Transitions `ship`, `cancel`, `refund`** — actions EasyAdmin (`linkToRoute`, affichées par `displayIf` selon `workflow->can()`) qui ouvrent une **page de confirmation** `GET|POST /admin/order/{entityId}/transition/{transition}` (`#[AdminRoute]`, exigence `ship|cancel|refund`). Le `GET` n'a aucun effet ; le `POST` (formulaire `ConfirmationType`, CSRF `submit`) appelle `App\Service\Admin\CommandeAdminService::appliquer(Order, string $transition)` :
    - liste blanche `ship`, `cancel`, `refund` (`checkout` et `pay` → `\InvalidArgumentException`) ;
    - `wrapInTransaction` + `refresh($commande, LockMode::PESSIMISTIC_WRITE)` (sérialise avec un paiement ou une autre action d'administration simultanés), puis `buildTransitionBlockerList()` ; blocage → `TransitionImpossibleException` (message flash, 303 vers la fiche) ; sinon `apply()` ;
    - aucun effet de bord : pas de remise en stock (`refund`, déjà tranché), pas d'email (voir points ouverts). Après une exception, l'EntityManager peut être fermé : le contrôleur se contente de rediriger.
16. **Paiement manuel** — action « Marquer comme payée » (affichée si `pending_payment`) vers une page de confirmation `GET|POST /admin/order/{entityId}/paiement-manuel` qui avertit : « à utiliser seulement si l'encaissement a été constaté hors passerelle ». Le `POST` appelle `CommandeAdminService::marquerPayee(Order): void`, qui génère `MANUEL-` + 16 caractères hexadécimaux (`random_bytes(8)`) et délègue à **`PaiementService::confirmer()`** : même verrou, même idempotence, même garde de stock, même décrémentation anti-survente et même email en outbox que le paiement client. `PaiementImpossibleException` → message flash. `recordPayment()` reste réservé à `PaiementService` et `OrderFactory` (garde-fou existant inchangé).

### Découpage du travail

17. Enchaînement : `admin-crud` → `dev-symfony` → `testeur` → `verificateur`. Aucune migration (aucun changement de schéma), donc pas d'agent `migrations`.
    - **`admin-crud` (Haiku)** : décisions 1 à 5, 8 (champs et options), 9 (champs, Vich, `MoneyField`, stock à la création seulement), 12 (champs, actions désactivées, champ `roles` désactivé pour soi-même), 13 et 14 (champs en lecture seule, filtres, gabarits de champs, badge). Rien qui écrive autre chose que les entités via les formulaires natifs.
    - **`dev-symfony` (Sonnet)** : décisions 6, 8 et 9 (contrôles serveur de suppression dans `deleteEntity()`), 10 (`StockService`, requête `augmenterStock`, formulaire et page d'ajustement), 15 et 16 (`CommandeAdminService`, exception, formulaire et pages de confirmation, actions), compteurs du tableau de bord (requêtes de dépôt).

### Fichiers

| Fichier | Statut | Agent |
| --- | --- | --- |
| `src/Controller/Admin/DashboardController.php` | créé | `admin-crud` (compteurs : `dev-symfony`) |
| `src/Controller/Admin/CategoryCrudController.php` | créé | `admin-crud` (`deleteEntity()` : `dev-symfony`) |
| `src/Controller/Admin/ProductCrudController.php` | créé | `admin-crud` (`deleteEntity()`, action d'ajustement : `dev-symfony`) |
| `src/Controller/Admin/UserCrudController.php` | créé | `admin-crud` |
| `src/Controller/Admin/OrderCrudController.php` | créé | `admin-crud` (actions de transition et paiement manuel : `dev-symfony`) |
| `src/Enum/OriginePaiement.php` | créé | `admin-crud` |
| `src/Service/Admin/StockService.php` | créé | `dev-symfony` |
| `src/Service/Admin/CommandeAdminService.php` | créé | `dev-symfony` |
| `src/Exception/TransitionImpossibleException.php` | créé | `dev-symfony` |
| `src/Form/Admin/AjustementStockType.php`, `src/Form/Admin/Model/AjustementStock.php` | créés | `dev-symfony` |
| `src/Form/Admin/ConfirmationType.php` | créé | `dev-symfony` |
| `src/Repository/ProductRepository.php` | modifié (`augmenterStock`, compteurs rupture / stock faible) | `dev-symfony` |
| `src/Repository/OrderItemRepository.php` | modifié (`existePourProduit`) | `dev-symfony` |
| `src/Repository/OrderRepository.php` | modifié (compte par statut) | `dev-symfony` |
| `templates/admin/dashboard.html.twig` | créé | `admin-crud` |
| `templates/admin/champ/{miniature,adresse,lignes_commande,origine_paiement}.html.twig` | créés | `admin-crud` |
| `templates/admin/produit/ajuster_stock.html.twig` | créé | `dev-symfony` |
| `templates/admin/commande/confirmation.html.twig` (transitions et paiement manuel) | créé | `dev-symfony` |
| `assets/admin.js`, `importmap.php` | créé / modifié | `admin-crud` |
| `templates/base.html.twig` | modifié (lien « Administration ») | `admin-crud` |
| `config/routes/test_admin.yaml`, `tests/Support/AdminFactice.php` | supprimés | `dev-symfony` |
| `tests/Controller/SecuriteControllerTest.php` | modifié (`/admin`) | `dev-symfony` |

Les gabarits de pages personnalisées étendent `@EasyAdmin/page/content.html.twig` ; libellés et messages en français.

## Tests attendus (`testeur`)

- **Accès** (`tests/Controller/Admin/AccesAdminTest.php`) : anonyme → redirection `/connexion` ; `ROLE_USER` → 403 sur `/admin` et chaque liste ; administrateur → 200 sur le tableau de bord, chaque liste et chaque fiche ; identifiant inconnu → 404 ; la page charge l'entrée `admin` (`csrf_protection_controller` présent dans l'importmap) ; aucun lien `GET` vers `/deconnexion`.
- **Produits** : création avec image (petit PNG en `UploadedFile`) et prix « 19,99 » → `1999` en base ; fichier non image refusé (422) ; le formulaire d'édition ne contient pas de champ `stock` ; **régression clé** : ouvrir l'édition, décrémenter le stock en DBAL, soumettre une modification du nom → le stock en base est celui de la décrémentation ; suppression d'un produit jamais commandé → supprimé ; d'un produit commandé → refusé (flash, toujours en base, y compris par `POST` direct sur la route de suppression).
- **Ajustement de stock** (`StockServiceTest` + fonctionnel) : +5, −3, retrait supérieur au stock → `StockInsuffisantException`, stock inchangé ; `delta` nul ou hors bornes → erreur de formulaire ; jeton CSRF invalide → rien n'est modifié ; produit inconnu → 404.
- **Catégories** : slug vide → calculé ; slug envoyé en édition → ignoré ; suppression d'une catégorie non vide → refusée sans 500 ; catégorie vide → supprimée.
- **Utilisateurs** : aucun `input[type=password]` ni hash dans les pages ; modification des rôles d'un autre utilisateur → `ROLE_ADMIN` ajouté / retiré ; un administrateur qui envoie `roles = []` sur sa propre fiche garde `ROLE_ADMIN` ; *new* et *delete* refusés.
- **Commandes** : *new*, *edit*, *delete* refusés et base inchangée ; aucun champ `status` dans une page ; badges *Simulé* (`FAKE-`) et *Manuel* (`MANUEL-`) ; `ship` depuis `paid` → `shipped` ; `ship` depuis `pending_payment` → refusé, inchangé ; `cancel` depuis `pending_payment` → `cancelled` ; `refund` depuis `paid` et `shipped` → `refunded`, stock inchangé ; transition inconnue → 404 ; `GET` de la page de confirmation sans effet ; CSRF invalide → non appliqué ; paiement manuel → `paid`, référence `MANUEL-…`, stock décrémenté, un email en file (`assertQueuedEmailCount(1)`) ; paiement manuel avec stock insuffisant → refusé, toujours `pending_payment`.
- **Unitaires** : `OriginePaiementTest` (préfixes, `null`, référence inconnue) ; `CommandeAdminServiceTest` (`pay` et `checkout` refusés par la liste blanche).
- **Architecture** (`tests/Architecture/`) : `->setStock(` absent de `src/` ; `->apply(` absent de `src/Controller/` ; garde-fous existants (`setStatus`, `recordPayment`, `DISABLE_COMPLETED_EVENT`) toujours verts.
- **Uploads en test** : faire pointer `vich_uploader.mappings.products.upload_destination` vers un dossier de `var/` dans `when@test` (sinon les tests écrivent dans `public/uploads/products/`).

## Alternatives écartées

| Alternative | Raison du rejet |
| --- | --- |
| Verrou optimiste `#[ORM\Version]` sur `Product` | Ne voit pas la décrémentation DQL de masse ; migration ; champ de version à faire transiter dans le formulaire EasyAdmin ; bloque toute édition (nom, prix) après chaque vente (décision 11). |
| Stock éditable dans le formulaire d'édition | Lecture-modification-écriture : écrase une vente concurrente (ADR 0004). |
| Ajustement par `UPDATE … SET stock = stock + :delta` avec `delta` signé | Erreur MariaDB 1690 sur colonne `UNSIGNED` dès que le résultat serait négatif ; deux requêtes à quantité positive sont plus sûres et réutilisent l'anti-survente. |
| Table de journal des mouvements de stock | Nouvelle entité et migration pour un démonstrateur ; la journalisation applicative suffit. À reconsidérer avec un vrai besoin de traçabilité. |
| Supprimer librement un produit commandé (`SET NULL`) | Rend impayables les commandes `pending_payment` qui le contiennent (garde `article_indisponible`) et perd le lien des lignes ; la désactivation couvre le besoin. |
| Actions de transition en `renderAsForm()` d'EasyAdmin | `POST` sans jeton CSRF ; pas d'étape de confirmation pour des opérations irréversibles. |
| Actions de transition en lien `GET` exécutant directement | Effet de bord sur un `GET` (préchargement, robots, CSRF). |
| Jeton CSRF de session dans l'URL de l'action | Jeton exposé dans l'historique et les journaux ; les formulaires Symfony + entrée `admin` traitent tous les cas avec le même mécanisme. |
| Charger `app.js` dans EasyAdmin | Importe Turbo, Stimulus et les styles néon dans le back-office (interférences avec le JavaScript d'EasyAdmin). |
| Passer `submit` en jeton de session | Modifie le comportement CSRF de toute la boutique pour un problème propre au back-office. |
| Paiement manuel par `recordPayment()` + `apply('pay')` dans le service d'administration | Duplique verrou, idempotence et garde ; contournerait le garde-fou `recordPayment` de l'ADR 0004. |
| `pay` dans la liste blanche de `CommandeAdminService` | Permettrait un `pay` sans référence ni transaction de paiement. |
| Création de comptes ou saisie de mot de passe dans l'administration | Manipulation de mots de passe en clair par un tiers ; inscription et fixtures suffisent. |
| Email modifiable par l'administrateur | Identifiant de connexion ; risque d'erreur ou de prise de contrôle de compte. À rouvrir si un besoin de support apparaît. |
| Contrôle « ne pas se retirer `ROLE_ADMIN` » dans `updateEntity()` | Plus de code qu'un champ désactivé, que Symfony Form ignore côté serveur. |
| Réponse 404 pour un non-administrateur | L'existence de `/admin` n'est pas un secret ; 403 est le code attendu par l'`access_control` existant. |

## Conséquences

- Aucune migration ; `workflow:dump order_process` inchangé (aucune place, aucune transition, aucune garde nouvelle).
- `docs/architecture/database-schema.md` : la ligne `ship` passe à « étape 11 » et `refund` à « étape 11, back-office » (à reporter par `redacteur-docs`).
- Après un ajout dans `importmap.php`, vérifier la page en navigateur : connexion à la boutique, puis création et édition d'un produit dans `/admin` (le cas CSRF de la décision 4 n'est pas reproductible sans JavaScript).
- Avec une vraie passerelle (Stripe), un paiement manuel suivi d'un paiement client donnerait un double encaissement (le second `confirmer()` échoue après capture) : à traiter en même temps que la capture différée (ADR 0004).
- `auditeur-securite` (étape 12) vérifiera l'upload, le CSRF du back-office et le contrôle d'accès.

## Points ouverts (choix produit, non tranchés)

- Prévenir le client par email lors d'une expédition, d'une annulation ou d'un remboursement par l'administration (non prévu ; se brancherait sur `completed.ship`, `completed.cancel`, `completed.refund` via l'outbox existante).
- Interdire l'expédition d'une commande `FAKE-` hors environnement de démonstration (aujourd'hui : simple avertissement).
- Seuil de « stock faible » du tableau de bord (3 proposé).

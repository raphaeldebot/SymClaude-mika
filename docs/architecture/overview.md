# Architecture applicative

Vue d'ensemble de la boutique « Les Flûtes Magiques » (démonstrateur e-commerce, Symfony 7.4 LTS, PHP 8.5, MariaDB 11.4). Ce document décrit le code tel qu'il existe ; les décisions et leurs alternatives sont dans les ADR de [`decisions/`](decisions/), le schéma SQL dans [database-schema.md](database-schema.md), l'environnement Docker dans [docker-setup.md](../devops/docker-setup.md).

Périmètre fonctionnel : catalogue (catégories « Ocarina » et « Pipeau »), compte client obligatoire, panier de session, tunnel de commande, paiement **simulé** (banque factice), back-office EasyAdmin. Aucun achat réel, aucune passerelle externe (Stripe est prévu, derrière l'interface `PaymentGatewayInterface`).

## 1. Couches

Le code suit une séparation simple, sans bus de commandes ni couche « domaine » distincte de Doctrine.

| Couche | Emplacement | Rôle |
| --- | --- | --- |
| Présentation HTTP | `src/Controller/`, `src/Controller/Admin/` | Contrôleurs maigres : routage, `#[IsGranted]`, `#[MapRequestPayload]`, `#[MapEntity]`, redirections. Aucune requête Doctrine complexe. |
| Présentation interactive | `src/Twig/Components/` (`#[AsLiveComponent]`), `templates/components/` | Panier et bouton d'ajout en Symfony UX Live : pas de `fetch()` manuel. |
| Services applicatifs | `src/Service/`, `src/Service/Admin/` | Logique métier et transactions : `CartService`, `CommandeService`, `PaiementService`, `InscriptionService`, `CommandeAdminService`, `StockService`. |
| Règles d'état | `src/Enum/OrderStatus.php`, `src/EventListener/Workflow/`, `src/EventSubscriber/` | Workflow `order_process`, gardes, effets de la transition `pay`. |
| Passerelle de paiement | `src/Payment/` | `PaymentGatewayInterface`, `FakePaymentGateway`. |
| Persistance | `src/Entity/`, `src/Repository/`, `migrations/` | Doctrine ORM 3.8 (DBAL 4.6), migrations uniquement. |
| Entrées / sorties | `src/Dto/`, `src/Mail/`, `src/Security/Voter/`, `src/Exception/` | DTO `readonly` validés, email de confirmation, voter `CommandeVoter`, exceptions métier. |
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
  - `AddToCartButton` : action `ajouter`, quantité modifiable (`#[LiveProp(writable: true)]`).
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

Les transitions administratives sont listées dans `CommandeAdminService::TRANSITIONS_AUTORISEES` (`ship`, `cancel`, `refund`) ; la route admin refuse tout autre nom. Chaque transition admin est journalisée (canal `admin`, §10).

Vérification du graphe : `docker compose exec php php bin/console workflow:dump order_process`.

## 5. Tunnel de commande

Décision : [ADR 0003](decisions/0003-tunnel-de-commande.md). Routes : `GET /commande` (récapitulatif, adresse), `POST /commande` (validation), `ROLE_USER`.

1. `CommandeService::preparer()` relit le panier en base et calcule une **empreinte** SHA-256 (uuid, quantité, prix unitaire). Panier vide : `PanierVideException` (redirection vers `/panier`).
2. À la validation, `CommandeService::passer()` vérifie l'empreinte (`hash_equals`). Si le panier a changé, réponse **409** avec le récapitulatif mis à jour.
3. Dans **une transaction** (`wrapInTransaction`) : création de `Order` avec `PostalAddress`, `addItem()` pour chaque ligne (snapshot), transition `checkout` **avant** le `flush`, puis `persist`.
4. Le panier est vidé après la validation de la transaction.
5. Les erreurs de saisie (`ValidationCommande`, `#[MapRequestPayload]`) sont réaffichées en **422** par `CommandeInvalideListener`, limité à la route `app_commande_valider`.
6. Le contrôleur redirige en **303** vers le démarrage du paiement (`PaiementService::demarrer()`), donc vers la passerelle active.

Il n'y a pas de réservation de stock au checkout : le stock n'est contrôlé et décrémenté qu'au paiement.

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

Décision : [ADR 0005](decisions/0005-back-office-easyadmin.md). EasyAdmin 5.10.

- `DashboardController` sur `/admin` (`#[IsGranted('ROLE_ADMIN')]`, `access_control` sur `^/admin` avec `IS_AUTHENTICATED_FULLY`).
- Menu : Produits (`ProductCrudController`, image Vich, action « Ajuster le stock » via `StockService::ajuster()`), Catégories, Commandes (`OrderCrudController`, lecture seule : pas de création, édition ni suppression ; transitions `ship`, `cancel`, `refund` et « Marquer comme payée »), Utilisateurs (`UserCrudController`).
- Les actions d'administration suivent le schéma « page de confirmation en GET sans effet, application en POST avec CSRF ».
- Le statut n'est jamais éditable depuis le formulaire : il ne change que par le workflow.

## 8. Catalogue et images

- Routes publiques : `/` et `/catalogue` (`app_accueil`, `app_catalogue`), `/catalogue/categorie/{slug}`, `/produit/{id}` (UUID). Seuls les produits actifs sont affichés.
- Images : `VichUploaderBundle`, mapping `products` (`public/uploads/products/`, namer `SmartUniqueNamer`). `delete_on_update` et `delete_on_remove` sont à `false` : l'image d'un snapshot de commande reste disponible.
- Miniatures : `LiipImagineBundle` avec le pilote `gd`, filtres `product_thumb` (300×300, outbound) et `product_large` (800×800, inset). Nginx sert `/uploads/products/` directement (cache 7 jours).

## 9. Messagerie : outbox Doctrine et worker

- `framework.messenger` : transport `async` en `doctrine://default?auto_setup=0` (table `messenger_messages`, créée par la migration `Version20261202091239`), routage `SendEmailMessage` vers `async`. Retry : 3 tentatives, multiplicateur 2 ; échecs dans le transport `failed` (table `messenger_messages`, `queue_name=failed`).
- Parce que le transport partage la connexion Doctrine, l'email de confirmation est **inscrit dans la même transaction** que la décrémentation du stock et la transition `pay` : un rollback n'envoie rien.
- Le service `worker` de `compose.yaml` consomme la file : `php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M`. Il redémarre toutes les heures (`restart: unless-stopped`).
- L'email (`App\Mail\ConfirmationCommandeEmail`, gabarits `emails/confirmation_commande.{html,txt}.twig`, expéditeur `app.email_expediteur`) part vers `mailer:1025` et s'affiche dans Mailpit (`http://localhost:8025`).
- Environnement de test : `MAILER_DSN=null://null`.

## 10. Sécurité

- **Authentification** (`config/packages/security.yaml`, firewall `main`) : `form_login` sur `/connexion` avec CSRF, déconnexion en POST avec CSRF, `remember_me` (14 jours, cookie `httponly`, `samesite: lax`), `login_throttling` (5 échecs par 15 minutes). Un listener (`ConnexionTempsConstantListener`) hache aussi pour un email inconnu afin de limiter l'oracle temporel.
- **Hachage** : `auto` (`PasswordAuthenticatedUserInterface`).
- **Contrôle d'accès** (`access_control`, première règle qui matche) : `^/admin` (`ROLE_ADMIN` + authentification complète), `^/compte`, `^/commande`, `^/paiement-factice` (`ROLE_USER`). Chaque contrôleur admin porte aussi `#[IsGranted('ROLE_ADMIN')]`.
- **Autorisations fines** : `CommandeVoter` (`COMMANDE_VOIR` pour le propriétaire, `COMMANDE_PAYER` pour le propriétaire d'une commande en attente). Un accès refusé renvoie **404**, pour ne pas révéler l'existence d'une commande d'autrui.
- **CSRF** : jetons à identifiants fixes (`submit`, `authenticate`, `logout`, `commande`, `paiement`, `paiement_factice`) en mode `stateless_token_ids`.
- **Inscription** : limite de 5 inscriptions par heure et par IP (`rate_limiter.inscription`, fenêtre glissante). Le message « Un compte existe déjà » est conservé (décision de l'utilisateur : énumération acceptée pour un démonstrateur).
- **En-têtes Nginx** : `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, CSP limitée à `frame-ancestors 'none'`. HSTS absent en dev (HTTP).
- **Secrets** : `APP_SECRET` est dans `.env.dev` (valeur de dev, à remplacer hors dev). Aucun secret de production n'est versionné.
- **Points ouverts avant préproduction** (voir `.claude/MEMORY.md`) : HSTS en HTTPS, `framework.trusted_proxies` (non configuré aujourd'hui : derrière un reverse proxy, la limite par IP deviendrait globale), pool Redis pour le rate limiter et store de verrou adapté à plusieurs serveurs (`LOCK_DSN=flock` en dev).

## 11. Journaux

Canaux Monolog (`config/packages/monolog.yaml`) :

| Canal | Contenu | Où |
| --- | --- | --- |
| `main` (dev) | Requêtes, erreurs, workflow | `var/log/dev.log` (canal `doctrine` exclu : le worker interrogeait la base chaque seconde) |
| `console` (dev) | Sortie des commandes | Console |
| `admin` | Audit du back-office : transitions, paiement manuel, ajustement de stock, modification des rôles d'un utilisateur (`monolog.logger.admin`, injecté dans `CommandeAdminService`, `StockService`, `UserCrudController`) | dev : `main` ; prod : `php://stderr` en JSON, niveau `info`, hors du tampon d'erreurs |
| `deprecation` | Dépréciations | prod : `php://stderr` |
| `main` (prod) | Erreurs seulement (`fingers_crossed`, tampon de 50 messages) | `php://stderr` en JSON |

Le canal `admin` enregistre l'identifiant de l'administrateur et de la commande, ainsi que les statuts avant et après (`CommandeAdminService::journaliser()`).

## 12. Points ouverts

- Filtre de catégories dans le catalogue : le contrôleur ne fournit pas encore la liste des catégories au gabarit.
- Expiration des commandes abandonnées en `pending_payment` : hors périmètre à ce jour.
- Traductions (anglais, allemand, néerlandais) : prévues, non mises en œuvre. Les libellés d'état passent déjà par le traducteur (`order.status.*`).
- Conditions générales de vente : pas de page à ce jour (case à définir).
- Étape 13 de `PLAN.md` (CI GitHub Actions, préproduction VPS) : à faire. Les documents `docs/devops/github-actions.md` et `docs/devops/vps-preprod.md` ne sont pas encore rédigés.

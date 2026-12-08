# Schéma de la base de données

Modèle de données de la boutique, tel que créé par les migrations (`Version20261202091239` : étape 4 ; `Version20261204092448` : adresse de livraison, étape 9 ; `Version20261207102912` : données de paiement, étape 10). Décisions et alternatives : [ADR 0001](decisions/0001-modele-de-donnees.md), [ADR 0002](decisions/0002-workflow-order-process-sur-enum.md), [ADR 0003](decisions/0003-tunnel-de-commande.md) et [ADR 0004](decisions/0004-paiement-factice-et-effets-de-pay.md).

- **SGBD :** MariaDB 11.4 (`utf8mb4`), Doctrine ORM 3.8 / DBAL 4.
- **Schéma piloté par les migrations uniquement** (`make:migration` puis `doctrine:migrations:migrate`), jamais `doctrine:schema:update --force`.
- **Nommage SQL :** stratégie `underscore` de Doctrine (`priceInCents` → `price_in_cents`).

## Règles transverses

| Règle | Application |
| --- | --- |
| Identifiants | **UUIDv7 pour toutes les entités** (`Category`, `Product`, `User`, `Order`, `OrderItem`). Type Doctrine `uuid` (Symfony Bridge) → `BINARY(16)` sur MariaDB (DBAL 4 n'y expose pas de type UUID natif). Propriété PHP typée `Symfony\Component\Uid\Uuid`, générée dans le constructeur par `Uuid::v7()` (pas de `GeneratedValue`) : l'identifiant existe avant le `flush`. |
| Montants | `int` en **centimes**, colonne `INT UNSIGNED`. **Aucun `float`, aucun `decimal`.** Devise unique : euro (TTC, voir « Questions ouvertes »). |
| Dates | `datetime_immutable` (`DATETIME` SQL), propriétés `\DateTimeImmutable`. |
| Images | Seul le nom de fichier est stocké (`VARCHAR(255)`), fichiers dans `public/uploads/products/` (mapping Vich `products`). |
| Textes traduisibles | Colonnes simples en français pour l'instant (`name`, `description`) ; aucun libellé d'état stocké en base (voir ADR 0001, « Traductions »). |

## Diagramme

```mermaid
erDiagram
    CATEGORY ||--o{ PRODUCT : "classe"
    PRODUCT |o--o{ ORDER_ITEM : "référencé par (SET NULL)"
    USER ||--o{ CUSTOMER_ORDER : "passe"
    CUSTOMER_ORDER ||--|{ ORDER_ITEM : "contient (CASCADE)"

    CATEGORY {
        binary16 id PK "UUIDv7"
        varchar100 name UK
        varchar120 slug UK
        text description "nullable"
        datetime created_at
        datetime updated_at
    }
    PRODUCT {
        binary16 id PK "UUIDv7"
        binary16 category_id FK "NOT NULL, RESTRICT"
        varchar150 name
        text description
        int_unsigned price_in_cents
        int_unsigned stock
        tinyint is_active
        varchar255 image_filename "nullable"
        datetime created_at
        datetime updated_at
    }
    USER {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password
        varchar100 first_name
        varchar100 last_name
        datetime created_at
    }
    CUSTOMER_ORDER {
        binary16 id PK "UUIDv7"
        binary16 user_id FK "NOT NULL, RESTRICT"
        varchar20 status "OrderStatus"
        varchar180 customer_email "snapshot"
        varchar200 shipping_recipient_name "PostalAddress"
        varchar255 shipping_line1 "PostalAddress"
        varchar255 shipping_line2 "PostalAddress, nullable"
        varchar20 shipping_postal_code "PostalAddress"
        varchar100 shipping_city "PostalAddress"
        char2 shipping_country_code "PostalAddress, ISO 3166-1"
        int_unsigned total_in_cents
        varchar100 payment_reference UK "nullable"
        datetime paid_at "nullable"
        datetime created_at
        datetime updated_at
    }
    ORDER_ITEM {
        binary16 id PK "UUIDv7"
        binary16 order_id FK "NOT NULL, CASCADE"
        binary16 product_id FK "nullable, SET NULL"
        varchar150 product_name "snapshot"
        varchar255 product_image "snapshot, nullable"
        int_unsigned unit_price_in_cents "snapshot"
        int_unsigned quantity
    }
```

## Entités

### `App\Entity\Category` — table `category`

Catégorie extensible, gérée dans EasyAdmin : l'ajout d'une catégorie est une simple ligne en base, **sans migration**. Seule catégorie connue à ce jour : « Ocarina » (les autres seront ajoutées par l'utilisateur — ne pas en inventer).

| Propriété | Type Doctrine | SQL | Null | Contraintes / remarques |
| --- | --- | --- | --- | --- |
| `id` | `uuid` | `BINARY(16)` PK | non | UUIDv7 généré dans le constructeur. |
| `name` | `string(100)` | `VARCHAR(100)` | non | Unique. `NotBlank`, `Length(max: 100)`, `UniqueEntity`. |
| `slug` | `string(120)` | `VARCHAR(120)` | non | Unique. `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')`, `Length(max: 120)`, `UniqueEntity`. Calculé depuis `name` à la création s'il est vide (`AsciiSlugger`), **jamais recalculé ensuite** (URL stables). |
| `description` | `text` | `LONGTEXT` | oui | Texte de présentation de la catégorie. |
| `products` | `OneToMany` → `Product` | — | — | Côté inverse (`mappedBy: 'category'`), aucune cascade. |
| `createdAt` | `datetime_immutable` | `DATETIME` | non | Fixé dans le constructeur. |
| `updatedAt` | `datetime_immutable` | `DATETIME` | non | Mis à jour par callback `PreUpdate`. |

Index : `UNIQ_category_name (name)`, `UNIQ_category_slug (slug)`.

### `App\Entity\Product` — table `product`

| Propriété | Type Doctrine | SQL | Null | Contraintes / remarques |
| --- | --- | --- | --- | --- |
| `id` | `uuid` | `BINARY(16)` PK | non | UUIDv7 ; utilisé dans les URL publiques (`/produit/{id}`, `Requirement::UUID_V7`). |
| `category` | `ManyToOne` → `Category` | `category_id BINARY(16)` FK | non | `inversedBy: 'products'`, `JoinColumn(nullable: false, onDelete: 'RESTRICT')` : une catégorie qui contient des produits ne peut pas être supprimée. `NotNull`. |
| `name` | `string(150)` | `VARCHAR(150)` | non | `NotBlank`, `Length(max: 150)`. Non unique (deux modèles peuvent porter le même nom). |
| `description` | `text` | `LONGTEXT` | non | `NotBlank`. |
| `priceInCents` | `integer` (`unsigned`) | `INT UNSIGNED` | non | Prix **TTC** en centimes. `Positive`, `LessThanOrEqual(10_000_000)` (100 000 €, garde-fou de saisie). |
| `stock` | `integer` (`unsigned`, `default 0`) | `INT UNSIGNED` | non | `PositiveOrZero`. `UNSIGNED` = filet de sécurité SQL (mode strict MariaDB : une décrémentation sous zéro échoue). |
| `active` | `boolean` (`default true`) | `TINYINT(1)` (`is_active`) | non | Masque le produit du catalogue sans le supprimer (préférer la désactivation à la suppression). |
| `imageFile` | *non mappé* (`?File`) | — | — | `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` (namespace `Vich\UploaderBundle\Mapping\Attribute` en Vich 3). `Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])`. Son setter met à jour `updatedAt` (sinon Vich ne détecte pas le changement). |
| `imageFilename` | `string(255)` | `VARCHAR(255)` | oui | Nom de fichier seul, jamais de BLOB. Null = produit sans image (gabarit avec image de remplacement). |
| `createdAt` | `datetime_immutable` | `DATETIME` | non | Constructeur. |
| `updatedAt` | `datetime_immutable` | `DATETIME` | non | `PreUpdate` + setter de `imageFile`. |

Classe annotée `#[Vich\Uploadable]` et `#[ORM\HasLifecycleCallbacks]`.

Index : `IDX_D34A04AD12469DE2 (category_id)` (créé par la FK, nom généré par Doctrine), `IDX_product_active_created (is_active, created_at)` pour la liste du catalogue (produits actifs, les plus récents d'abord).

### `App\Entity\User` — table `user`

| Propriété | Type Doctrine | SQL | Null | Contraintes / remarques |
| --- | --- | --- | --- | --- |
| `id` | `uuid` | `BINARY(16)` PK | non | UUIDv7. |
| `email` | `string(180)` | `VARCHAR(180)` | non | Unique, identifiant de connexion. `NotBlank`, `Email`, `Length(max: 180)`, `UniqueEntity`. Normalisé en minuscules dans le setter. |
| `roles` | `json` | `JSON` (`LONGTEXT` + `CHECK json_valid` sur MariaDB) | non | `ROLE_USER` toujours ajouté par `getRoles()`. |
| `password` | `string(255)` | `VARCHAR(255)` | non | Hash uniquement (hacheur `auto`). Le mot de passe en clair n'est jamais mappé. |
| `firstName` | `string(100)` | `VARCHAR(100)` | non | `NotBlank`, `Length(max: 100)`. |
| `lastName` | `string(100)` | `VARCHAR(100)` | non | `NotBlank`, `Length(max: 100)`. |
| `orders` | `OneToMany` → `Order` | — | — | Côté inverse, aucune cascade. |
| `createdAt` | `datetime_immutable` | `DATETIME` | non | Constructeur. |

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface` ; `getUserIdentifier()` renvoie l'email. Le repository implémente `PasswordUpgraderInterface`.

Index : `UNIQ_user_email (email)`.

### `App\Entity\Order` — table `customer_order`

`ORDER` est un mot réservé SQL : la table s'appelle `customer_order` (`#[ORM\Table(name: 'customer_order')]`), la classe reste `Order`.

| Propriété | Type Doctrine | SQL | Null | Contraintes / remarques |
| --- | --- | --- | --- | --- |
| `id` | `uuid` | `BINARY(16)` PK | non | UUIDv7 ; sert aussi de référence affichée (forme courte possible à l'affichage, sans colonne dédiée). |
| `user` | `ManyToOne` → `User` | `user_id BINARY(16)` FK | non | `inversedBy: 'orders'`, `JoinColumn(nullable: false, onDelete: 'RESTRICT')` : l'historique comptable n'est pas supprimé avec le compte. |
| `status` | `string(20)`, `enumType: OrderStatus::class` | `VARCHAR(20)` | non | **Marking du workflow `order_process`.** Initialisé à `OrderStatus::Cart` dans le constructeur ; ensuite modifié **uniquement** par le workflow (voir plus bas). |
| `customerEmail` | `string(180)` | `VARCHAR(180)` | non | Copie de l'email du client au moment de la commande (destinataire de la confirmation, historique stable même si le compte change d'email). |
| `shippingAddress` | `Embedded(PostalAddress, columnPrefix: 'shipping_')` | colonnes `shipping_*` | voir ci-dessous | Adresse de livraison **copiée** au checkout (snapshot, ADR 0003). Fixée dans le constructeur, aucun setter. |
| `items` | `OneToMany` → `OrderItem` | — | — | `mappedBy: 'order'`, `cascade: ['persist']`, **pas** d'`orphanRemoval` (les lignes ne sont jamais retirées). |
| `totalInCents` | `integer` (`unsigned`) | `INT UNSIGNED` | non | Total TTC en centimes, recalculé par `addItem()` ; invariant : `totalInCents === Σ(unitPriceInCents × quantity)`. |
| `paymentReference` | `string(100)` | `VARCHAR(100)` | oui | Référence de la transaction chez la passerelle (`FAKE-…`, `DEMO-…`, plus tard identifiant Stripe). **Unique** : une transaction ne paie qu'une commande, rejeu de webhook idempotent (ADR 0004). |
| `paidAt` | `datetime_immutable` | `DATETIME` | oui | Date du paiement. Avec `paymentReference`, écrite une seule fois par `recordPayment()`. |
| `createdAt` | `datetime_immutable` | `DATETIME` | non | Constructeur. |
| `updatedAt` | `datetime_immutable` | `DATETIME` | non | `PreUpdate` (donc à chaque transition persistée). |

Comportement de l'agrégat :

- `__construct(User $user, PostalAddress $shippingAddress)` : génère l'UUID, copie `customerEmail`, fixe l'adresse de livraison, `status = OrderStatus::Cart`, `totalInCents = 0`, dates.
- `addItem(Product $product, int $quantity): OrderItem` : crée la ligne par snapshot (`OrderItem` ci-dessous) et recalcule le total. Lève une `\LogicException` si la commande n'est plus en `cart`, si `quantity < 1` ou si le produit figure déjà dans la commande (le `CartService` agrège les quantités en amont).
- `getStatus(): OrderStatus` ; `setStatus(OrderStatus $status, array $context = []): void` **réservé au marking store** (PHPDoc `@internal`, voir ADR 0002) — interdit partout ailleurs.
- `recordPayment(string $reference): void` : enregistre la référence et `paidAt` ; lève une `\LogicException` si la commande n'est pas `pending_payment` ou si un paiement est déjà enregistré. Ne modifie **pas** le statut : appelée par `PaiementService::confirmer()` juste avant la transition `pay` (et par `OrderFactory` pour les données de démo). Invariant : une commande `paid`, `shipped` ou `refunded` a une référence et une date de paiement.

Index : `IDX_order_user_created (user_id, created_at)` (« mes commandes »), `IDX_order_status (status)` (filtres du back-office), `UNIQ_order_payment_reference (payment_reference)` (plusieurs `NULL` admis par MariaDB).

### `App\Entity\PostalAddress` — Embeddable (colonnes `shipping_*` de `customer_order`)

Objet valeur immuable (ADR 0003) : propriétés `readonly`, aucun setter, classe `final` (les Embeddables ne sont pas proxifiés). Le constructeur normalise les valeurs (`trim`, code pays et code postal en majuscules, complément vide → `null`). La validation des saisies est portée par le DTO `App\Dto\ValidationCommande`, pas par l'Embeddable.

| Propriété | Type Doctrine | SQL (`customer_order`) | Null | Remarques |
| --- | --- | --- | --- | --- |
| `recipientName` | `string(200)` | `shipping_recipient_name VARCHAR(200)` | non | Nom complet du destinataire (pré-rempli avec prénom + nom du compte, modifiable). |
| `line1` | `string(255)` | `shipping_line1 VARCHAR(255)` | non | Numéro et voie. |
| `line2` | `string(255)` | `shipping_line2 VARCHAR(255)` | oui | Complément (bâtiment, étage…). |
| `postalCode` | `string(20)` | `shipping_postal_code VARCHAR(20)` | non | Chaîne (codes à zéro initial, codes alphanumériques étrangers). Format contrôlé par pays (`PaysLivraison` : 4 chiffres pour la Belgique). |
| `city` | `string(100)` | `shipping_city VARCHAR(100)` | non | |
| `countryCode` | `string(2, fixed)` | `shipping_country_code CHAR(2)` | non | ISO 3166-1 alpha-2 ; valeurs admises par l'enum `App\Enum\PaysLivraison` (Belgique seule : code postal à 4 chiffres). Libellé via `Symfony\Component\Intl\Countries`. |

### `App\Entity\OrderItem` — table `order_item`

Ligne de commande = **archive immuable** : toutes les valeurs sont fixées dans le constructeur, aucune méthode de modification.

| Propriété | Type Doctrine | SQL | Null | Contraintes / remarques |
| --- | --- | --- | --- | --- |
| `id` | `uuid` | `BINARY(16)` PK | non | UUIDv7. |
| `order` | `ManyToOne` → `Order` | `order_id BINARY(16)` FK | non | `inversedBy: 'items'`, `JoinColumn(nullable: false, onDelete: 'CASCADE')`. |
| `product` | `ManyToOne` → `Product` | `product_id BINARY(16)` FK | oui | `JoinColumn(nullable: true, onDelete: 'SET NULL')` : lien conservé pour la décrémentation du stock et les statistiques ; la ligne survit à la suppression du produit grâce au snapshot. |
| `productName` | `string(150)` | `VARCHAR(150)` | non | **Snapshot** de `Product::name`. |
| `productImage` | `string(255)` | `VARCHAR(255)` | oui | **Snapshot** de `Product::imageFilename` (le fichier est conservé, voir « Images et snapshot »). |
| `unitPriceInCents` | `integer` (`unsigned`) | `INT UNSIGNED` | non | **Snapshot** de `Product::priceInCents`. |
| `quantity` | `integer` (`unsigned`) | `INT UNSIGNED` | non | `≥ 1` (contrôlé dans le constructeur). |

- Constructeur interne appelé par `Order::addItem()` : `new OrderItem(Order $order, Product $product, int $quantity)` lit le produit **une seule fois** et copie nom, image et prix.
- `getLineTotalInCents(): int` = `unitPriceInCents * quantity` (calculé, non stocké).
- Propriétés déclarées `readonly` (Doctrine 3 hydrate les propriétés `readonly`) ; la classe n'est pas `final` (proxies Doctrine).

Index : `UNIQ_order_item_order_product (order_id, product_id)` — un produit au plus une fois par commande (MariaDB accepte plusieurs `NULL` dans un index unique, donc les lignes dont le produit a été supprimé ne gênent pas).

## Relations et suppressions

| Relation | Côté propriétaire | `ON DELETE` | Cascade Doctrine | Justification |
| --- | --- | --- | --- | --- |
| `Category` 1 — n `Product` | `Product.category` | `RESTRICT` | aucune | Pas de produit orphelin ; vider ou réaffecter la catégorie avant de la supprimer. |
| `Product` 0..1 — n `OrderItem` | `OrderItem.product` | `SET NULL` | aucune | L'historique des commandes ne dépend pas du catalogue. |
| `User` 1 — n `Order` | `Order.user` | `RESTRICT` | aucune | Conservation de l'historique des commandes. |
| `Order` 1 — n `OrderItem` | `OrderItem.order` | `CASCADE` | `persist` | Les lignes n'existent pas sans leur commande. |

## Images et snapshot

Le snapshot `OrderItem.productImage` stocke un nom de fichier : si Vich supprimait l'ancien fichier lors d'un remplacement ou d'une suppression de produit, l'image des commandes passées deviendrait introuvable. Le mapping `products` est donc configuré avec `delete_on_update: false` et `delete_on_remove: false` ; un nettoyage des fichiers orphelins (référencés ni par `Product` ni par `OrderItem`) pourra être ajouté plus tard sous forme de commande console. Les gabarits doivent prévoir une image de remplacement si le fichier manque.

## Enum `App\Enum\OrderStatus`

`enum OrderStatus: string` — les valeurs sont les noms des places du workflow :

| Cas | Valeur |
| --- | --- |
| `Cart` | `cart` |
| `PendingPayment` | `pending_payment` |
| `Paid` | `paid` |
| `Shipped` | `shipped` |
| `Cancelled` | `cancelled` |
| `Refunded` | `refunded` |

L'enum implémente `Symfony\Contracts\Translation\TranslatableInterface` : son libellé (« En attente de paiement »…) vient du traducteur (`translations/messages.fr.yaml`, clés `order.status.<valeur>`), jamais de la base — la traduction en/de/nl n'exigera aucune migration. L'enum ne déclare aucune constante (le motif `FQCN::*` du workflow les prendrait pour des places).

## Workflow `order_process` (définition en place)

`config/packages/workflow.yaml` :

```yaml
framework:
    workflows:
        order_process:
            type: state_machine
            audit_trail:
                enabled: '%kernel.debug%'
            marking_store:
                type: method
                property: status
            supports:
                - App\Entity\Order
            initial_marking: !php/enum App\Enum\OrderStatus::Cart
            places: 'App\Enum\OrderStatus::*'
            transitions:
                checkout:
                    from: !php/enum App\Enum\OrderStatus::Cart
                    to: !php/enum App\Enum\OrderStatus::PendingPayment
                pay:
                    from: !php/enum App\Enum\OrderStatus::PendingPayment
                    to: !php/enum App\Enum\OrderStatus::Paid
                ship:
                    from: !php/enum App\Enum\OrderStatus::Paid
                    to: !php/enum App\Enum\OrderStatus::Shipped
                cancel:
                    from:
                        - !php/enum App\Enum\OrderStatus::Cart
                        - !php/enum App\Enum\OrderStatus::PendingPayment
                    to: !php/enum App\Enum\OrderStatus::Cancelled
                refund:
                    from:
                        - !php/enum App\Enum\OrderStatus::Paid
                        - !php/enum App\Enum\OrderStatus::Shipped
                    to: !php/enum App\Enum\OrderStatus::Refunded
```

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

| Transition | Déclencheur | Étape |
| --- | --- | --- |
| `checkout` | Validation du checkout (`CommandeService::passer()`) : création de la commande depuis le panier (snapshot des lignes et de l'adresse) puis passage en attente de paiement **avant le flush**, dans **une seule transaction** (ADR 0003). Garde : commande non vide (`CheckoutGuardListener`). | 9 |
| `pay` | Bouton « Simuler Succès » de `FakePaymentController`, ou « Marquer comme payée » en back-office ; toujours via `PaiementService::confirmer()` : transaction, verrou sur la commande, `recordPayment()` puis transition. Garde `PayGuardListener` : produit présent et stock suffisant (contrôle de lecture). `CommandePayeeSubscriber` sur `workflow.order_process.completed.pay` : décrémentation conditionnelle du stock (`UPDATE … WHERE stock >= :q`, anti-survente) puis email de confirmation mis en file dans la même transaction (outbox Messenger/Doctrine) — ADR 0004. | 10 |
| *(aucune)* | « Simuler Échec » : la commande **reste** en `pending_payment` (message flash, retour sur la page de la commande, nouvel essai possible). | 10 |
| `cancel` | « Simuler Abandon » (depuis `pending_payment`, via `PaiementService::abandonner()`) ; annulation depuis le back-office (`cart` ou `pending_payment`). | 10 / 11 |
| `ship` | Back-office EasyAdmin (`CommandeAdminService`, liste blanche `ship`, `cancel`, `refund`), expédition simulée. | 11 |
| `refund` | Back-office, remboursement simulé. La remise en stock n'est **pas** automatique (décision de l'utilisateur). | 11 |

Marking store : `MethodMarkingStore` (type `method`, `property: status`). Depuis Symfony 7.4 il prend en charge les `BackedEnum` : en lecture il convertit `getStatus()` en valeur (`->value`), en écriture il détecte le type `OrderStatus` du premier paramètre de `setStatus()` et appelle `OrderStatus::from()`. La colonne `status` reste donc typée enum côté PHP et `VARCHAR(20)` côté SQL.

Vérification : `docker compose exec php php bin/console workflow:dump order_process`.

## Table technique `messenger_messages` (file Messenger)

Créée par `Version20261202091239` (transport Doctrine `async` et `failed`, `auto_setup=0` : la table n'est pas créée à la volée). Elle n'a pas d'entité Doctrine.

| Colonne | Type SQL | Rôle |
| --- | --- | --- |
| `id` | `BIGINT AUTO_INCREMENT` PK | Identifiant du message. |
| `body`, `headers` | `LONGTEXT` | Message sérialisé (email `SendEmailMessage`) et enveloppe. |
| `queue_name` | `VARCHAR(190)` | `async` en file normale, `failed` après épuisement des tentatives. |
| `created_at`, `available_at`, `delivered_at` | `DATETIME` | Envoi, disponibilité (retry) et livraison au worker. |

Index : `(queue_name, available_at, delivered_at, id)`. Le message est inséré sur la **même connexion** que la transaction de paiement (outbox, ADR 0004) : un rollback supprime aussi l'envoi.

## Points ouverts (non modélisés volontairement)

Questions de l'ADR 0001 tranchées le 2026-12-02 (voir `.claude/MEMORY.md`) : adresse copiée dans `Order` (Embeddable, ci-dessus), compte obligatoire, prix TTC sans ventilation de TVA, sans frais de port, aucune caractéristique d'instrument modélisée, pas de remise en stock automatique au remboursement. Tranchés à l'étape 9 (ADR 0003) : Belgique seule (code postal à 4 chiffres), pas de téléphone du destinataire. Données de paiement (`paymentReference`, `paidAt`) conçues à l'étape 10 (ADR 0004).

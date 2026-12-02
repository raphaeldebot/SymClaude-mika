# 0001 — Modèle de données de la boutique

- **Date :** 2026-12-02
- **Statut :** accepté (conception ; implémentation à l'étape 4 par `dev-symfony` puis `migrations`)
- **Détail du schéma :** [database-schema.md](../database-schema.md)

## Contexte

L'étape 4 de `PLAN.md` fixe le modèle Doctrine de la boutique (catalogue de pipeaux et apparentés, public de passionnés et de collectionneurs). Contraintes imposées (CLAUDE.md §4.1, cahier des charges §4) : UUIDv7 pour `Product`, `Order`, `User` ; montants en centimes `int` ; nom de fichier d'image en `VARCHAR(255)` ; `OrderItem` en snapshot immuable ; statut porté par l'enum `App\Enum\OrderStatus` et piloté par le workflow `order_process`. L'utilisateur a choisi une **catégorie extensible** gérée dans EasyAdmin (seule catégorie connue : ocarina) et prévoit des traductions (en, de, nl) plus tard.

## Décisions

1. **Cinq entités** : `Category`, `Product`, `User`, `Order` (table `customer_order`, `ORDER` étant réservé en SQL), `OrderItem`.
2. **UUIDv7 partout**, y compris `Category` et `OrderItem` : une seule convention, aucun identifiant séquentiel exposé. Type Doctrine `uuid` (→ `BINARY(16)` sur MariaDB), propriété typée `Uuid`, valeur générée dans le constructeur (`Uuid::v7()`) plutôt que par un générateur Doctrine : l'identifiant est connu avant le `flush` (panier en session, événements, tests unitaires sans base).
3. **Catégorie = entité** `Category` (nom unique, **slug** unique calculé une fois depuis le nom puis figé, description facultative). `Product.category` obligatoire, `ON DELETE RESTRICT`. Aucune donnée de catégorie dans les migrations : les catégories sont créées dans le back-office ou par les fixtures.
4. **Pas de slug sur `Product`** : l'URL publique utilise l'UUID (règle imposée).
5. **Stock = colonne `Product.stock` `INT UNSIGNED`** ; la décrémentation (étape 10) se fera par une requête conditionnelle atomique (`UPDATE … SET stock = stock - :q WHERE id = :id AND stock >= :q`) dans la transaction du paiement, l'`UNSIGNED` servant de filet de sécurité en mode strict.
6. **Montants** : `INT UNSIGNED` en centimes (`priceInCents`, `unitPriceInCents`, `totalInCents`), prix **TTC**, devise unique euro, aucune colonne de devise. Le total de ligne est calculé, le total de commande est stocké (historique, tri, filtres) et maintenu par l'agrégat `Order::addItem()`.
7. **Snapshot `OrderItem`** : `productName`, `productImage`, `unitPriceInCents` copiés dans le constructeur, propriétés `readonly`, aucune méthode de modification. Lien `product` conservé mais facultatif (`ON DELETE SET NULL`). Unicité `(order_id, product_id)`.
8. **Fichiers d'image conservés** : mapping Vich `products` en `delete_on_update: false` et `delete_on_remove: false`, pour que l'image d'un snapshot reste disponible après remplacement ou suppression du produit.
9. **Désactivation plutôt que suppression** : booléen `Product.active` ; `User → Order` en `RESTRICT` (historique conservé), `Order → OrderItem` en `CASCADE`.
10. **Email du client copié** dans `Order.customerEmail` au moment de la commande.
11. **Traductions** : colonnes simples en français pour l'instant ; aucun libellé d'état stocké en base (`OrderStatus` implémente `TranslatableInterface`, libellés dans `translations/`). La future traduction du catalogue passera par des entités de traduction (`ProductTranslation`, `CategoryTranslation` avec `locale`) ou un bundle dédié, sans casser le schéma actuel (les colonnes actuelles deviendront la valeur de repli française). Le snapshot `productName` reste dans la langue de l'achat, ce qui est voulu.
12. **Dates** : `datetime_immutable`, `createdAt` au constructeur, `updatedAt` par callback `PreUpdate` (pas de bundle d'extensions Doctrine).

## Alternatives écartées

| Alternative | Raison du rejet |
| --- | --- |
| Clé entière auto-incrémentée pour `Category` / `OrderItem` | Deux conventions d'identifiant dans le même projet, et identifiants séquentiels visibles dans le back-office ou d'éventuelles URL. Gain de place négligeable à cette échelle. |
| `GeneratedValue(strategy: 'CUSTOM')` + `doctrine.uuid_generator` | Identifiant indisponible avant `flush`, incompatible avec des propriétés `readonly`. |
| Sous-types en `enum` PHP ou en type SQL `ENUM` | Ajout d'une catégorie = modification de code + migration, contraire au choix « catégorie extensible ». |
| Type SQL `ENUM` pour `status` (type DBAL `enum`) | Migration à chaque évolution de l'enum ; `VARCHAR(20)` + `enumType` suffit et reste portable. |
| `DECIMAL` ou `float` pour les montants | `float` interdit ; `DECIMAL` impose des chaînes en PHP ; les centimes `int` sont exacts et simples. |
| Table de mouvements de stock | Pertinent pour l'inventaire réel, disproportionné pour un bac à sable ; reste possible plus tard sans casser `Product.stock`. |
| Slug sur `Product` | L'URL avec UUID est imposée ; un slug ajouterait une redirection canonique sans exigence. |
| Copier l'image dans un dossier propre aux commandes | Duplication de fichiers ; conserver les fichiers Vich suffit. |
| Numéro de commande lisible (`CMD-2026-000123`) en colonne | Nécessite une séquence et sa gestion concurrente ; l'UUIDv7 (éventuellement abrégé à l'affichage) suffit pour l'instant. |
| Lignes de commande modifiables (`orphanRemoval`, setters) | Contraire au snapshot immuable. |

## Conséquences

- Les colonnes UUID sont binaires : illisibles directement dans phpMyAdmin (utiliser `BIN_TO_UUID()` ou la console).
- Supprimer une catégorie non vide échoue (contrainte SQL) : le back-office doit l'expliquer (étape 11).
- Les fichiers d'image orphelins s'accumulent : prévoir plus tard une commande de nettoyage qui vérifie `Product.imageFilename` **et** `OrderItem.productImage`.
- `EasyAdmin` : `MoneyField` stocke déjà en centimes (`storedAsCents` vrai par défaut) ; `status` et les lignes de commande doivent être en lecture seule.
- `Order` reste en `cart` uniquement le temps de la construction de la commande au checkout : le panier actif vit en session (`CartService`), pas en base.

## Questions pour l'utilisateur (non tranchées, options recommandées)

1. **Adresse de livraison** — *Recommandé :* un `Embeddable` `PostalAddress` (nom, rue, code postal, ville, pays) copié dans `Order` au checkout (snapshot), sans carnet d'adresses sur `User`. *Alternative :* entité `Address` liée à `User` + copie dans `Order`. Rien n'est modélisé avant la réponse ; l'ajout se fera à l'étape 9 par une migration dédiée.
2. **Commandes invitées** — *Recommandé :* compte obligatoire (`Order.user` non nul). `customerEmail` est déjà copié, ce qui permettrait plus tard de rendre `user` facultatif.
3. **TVA** — *Recommandé :* prix saisis et affichés TTC, sans ventilation de TVA (bac à sable B2C). *Alternative :* taux par produit ou par catégorie, montants HT/TVA figés dans `OrderItem`.
4. **Frais de port** — *Recommandé :* aucun pour l'instant. *Alternative :* colonne `shippingCostInCents` sur `Order` (forfait).
5. **Caractéristiques des instruments** (tonalité, matériau, nombre de trous…) — intéressantes pour des collectionneurs, mais propres à chaque catégorie : à définir par l'utilisateur avant toute modélisation (colonne `JSON` d'attributs ou entités dédiées).
6. **Remboursement** — la transition `refund` doit-elle remettre les articles en stock ? *Recommandé :* non automatiquement (décision du back-office), à concevoir avec l'étape « plus tard ».
7. **Prénom et nom obligatoires à l'inscription** — *Recommandé :* oui (formule de politesse de l'email, futur nom du destinataire).
8. **Libellé « pipeaux »** — point déjà ouvert dans `MEMORY.md`, sans effet sur le schéma (la famille n'apparaît dans aucune colonne).

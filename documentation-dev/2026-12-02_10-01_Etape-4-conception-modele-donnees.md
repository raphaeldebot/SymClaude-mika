# Étape 4 — Conception du modèle de données et du workflow

- **Date** : 2026-12-02 10:01
- **Branche** : feature/06-modele-donnees

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, questions à l'utilisateur, report des décisions dans `MEMORY.md`, rédaction de la fiche |
| architecte | opus | Conception du schéma, du workflow `order_process` et du plan d'implémentation ; ADR 0001 et 0002 — terminé |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé
- `docs/architecture/decisions/0002-workflow-order-process-sur-enum.md` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-01_Etape-4-conception-modele-donnees.md` — créé

## Résumé des changements

- Cinq entités conçues : `Category`, `Product`, `User`, `Order` (table `customer_order`, `ORDER` étant un mot réservé SQL), `OrderItem`.
- UUIDv7 pour toutes les entités, générés dans le constructeur (`BINARY(16)` sur MariaDB) ; montants en centimes `INT UNSIGNED`, prix TTC en euros.
- `Category` avec slug unique figé ; stock en colonne de `Product` ; `OrderItem` en snapshot `readonly`, lien produit en `SET NULL` à la suppression.
- Suppression restreinte d'une catégorie avec produits et d'un utilisateur avec commandes ; cascade des lignes à la suppression d'une commande.
- Workflow `order_process` : places issues de l'enum `App\Enum\OrderStatus`, marking store `method` (enum pris en charge nativement par Symfony 7.4, vérifié dans les sources), transitions `checkout`, `pay`, `ship`, `cancel`, `refund`. `Order::setStatus()` réservé au marking store, protégé par un test garde-fou.
- Vich : `delete_on_update` et `delete_on_remove` à `false` pour ne pas casser les images des commandes passées.
- Décisions de l'utilisateur sur les questions de l'ADR 0001 : adresse de livraison copiée dans `Order` (étape 9), compte obligatoire, prix TTC sans TVA ventilée ni frais de port, pas de remise en stock automatique au remboursement.
- Restent ouverts : caractéristiques des instruments, prénom/nom obligatoires (prévus par défaut), `default_locale: fr`.

## Raison

Étape 4 de `PLAN.md` : concevoir le modèle avant d'écrire le code, en respectant CLAUDE.md §4.1 et §4.3, et en anticipant le panier, le checkout, le paiement et l'admin.

## Vérification

Sans objet (aucun code applicatif modifié ; conception et documentation seulement).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (modèle de données et workflow par `architecte`, questions tranchées par l'utilisateur), « Points ouverts ».

## Message de commit proposé

```
docs: conception du modèle de données et du workflow order_process (ADR 0001, 0002)
```

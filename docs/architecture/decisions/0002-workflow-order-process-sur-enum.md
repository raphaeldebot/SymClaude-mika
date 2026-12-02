# 0002 — Workflow `order_process` adossé à l'enum `OrderStatus`

- **Date :** 2026-12-02
- **Statut :** accepté (configuration posée à l'étape 4 ; transitions branchées aux étapes 9 à 11)
- **Détail :** [database-schema.md](../database-schema.md#workflow-order_process-définition-cible)

## Contexte

Le statut d'une commande est porté par `App\Enum\OrderStatus` (BackedEnum) et ne doit changer que par les transitions du `state_machine` `order_process` (CLAUDE.md §4.3), jamais par un `setStatus()` manuel. Or le marking store du composant Workflow a besoin d'un moyen public d'écrire l'état sur l'entité.

Vérifié sur les sources installées (Symfony 7.4) : la configuration accepte des `BackedEnum` (`!php/enum`) pour `initial_marking`, `from`, `to`, et un motif `FQCN::*` pour `places` ; `MethodMarkingStore` lit un enum (via `->value`) et, à l'écriture, appelle `OrderStatus::from()` si le premier paramètre du setter est typé enum. Un essai isolé (enum + entité factices, `Processor` de configuration et `MethodMarkingStore`) l'a confirmé.

## Décision

- `type: state_machine`, `marking_store: { type: method, property: status }`, `supports: App\Entity\Order`.
- `places: 'App\Enum\OrderStatus::*'` : l'enum est l'**unique source** des places (ajouter un état = ajouter un cas). Conséquence : l'enum ne doit déclarer **aucune constante**.
- `initial_marking`, `from` et `to` écrits en `!php/enum App\Enum\OrderStatus::…` : une faute de frappe fait échouer la compilation du conteneur au lieu de créer une place fantôme.
- Transitions : `checkout` (cart → pending_payment), `pay` (pending_payment → paid), `ship` (paid → shipped), `cancel` (cart | pending_payment → cancelled), `refund` (paid | shipped → refunded). L'échec de paiement n'est pas une transition.
- `Order::setStatus(OrderStatus $status, array $context = []): void` existe **uniquement pour le marking store** : PHPDoc `@internal`, commentaire explicite, et un test garde-fou échoue si `->setStatus(` apparaît dans `src/` hors de `Order`. Le code métier passe toujours par `WorkflowInterface $orderProcessStateMachine` (`can()` / `apply()`).
- Le constructeur d'`Order` initialise `status` à `OrderStatus::Cart` (identique à `initial_marking`) : initialisation, pas transition.
- `audit_trail` activé en mode debug.

## Alternatives écartées

| Alternative | Raison du rejet |
| --- | --- |
| Marking store personnalisé (service) écrivant par réflexion ou closure liée, sans setter public | Plus de code et de « magie » pour un gain limité ; le garde-fou par test suffit et reste lisible pour des apprenants. |
| Propriété publique à visibilité asymétrique (`public private(set)`) | Le marking store écrit depuis l'extérieur de la classe : l'écriture échouerait. |
| Places en chaînes littérales dans le YAML | Duplication avec l'enum, risque de divergence silencieuse. |
| Statut stocké en chaîne simple, conversion manuelle en enum | Perd le typage PHP et la conversion native du marking store 7.4. |
| `cancel` depuis `paid` | Une commande payée s'annule par un remboursement (`refund`), pas par une annulation. |

## Conséquences

- `workflow:dump order_process` reflète directement les cas de l'enum.
- `lint:yaml` lit `!php/enum` (il active `PARSE_CONSTANT`) : pas d'option supplémentaire nécessaire.
- Les écouteurs métier s'abonnent aux événements nommés (`workflow.order_process.completed.pay`, etc.) ; les gardes éventuelles (commande non vide pour `checkout`, stock suffisant pour `pay`) seront conçues aux étapes 9 et 10.
- EasyAdmin ne doit jamais exposer `status` en champ modifiable : uniquement des actions qui appliquent des transitions (étape 11).

# 0003 — Tunnel de commande : adresse en Embeddable, création atomique et transition `checkout`

- **Date :** 2026-12-04
- **Statut :** accepté (conception ; implémentation à l'étape 9 par `dev-symfony`, migration par `migrations`, tests par `testeur`)
- **Détail du schéma :** [database-schema.md](../database-schema.md)
- **S'appuie sur :** [ADR 0001](0001-modele-de-donnees.md) (modèle de données), [ADR 0002](0002-workflow-order-process-sur-enum.md) (workflow)
- **Mis à jour le 2026-12-07 :** redirection vers le paiement, voir [ADR 0004](0004-paiement-factice-et-effets-de-pay.md) (décisions 10 et 11, conséquences).

## Contexte

L'étape 9 de `PLAN.md` relie le panier de session (`CartService`) à la commande persistée. Décisions déjà prises par l'utilisateur (`.claude/MEMORY.md`, 2026-12-02) : **compte obligatoire**, adresse de livraison **copiée dans `Order`** sous forme d'Embeddable (sans carnet d'adresses), prix **TTC sans ventilation de TVA**, **sans frais de port**. Règles imposées : snapshot immuable `OrderItem`, création « dans une transaction », statut modifié **uniquement** par le workflow `order_process` (transition `checkout`), DTO `readonly` validé par `#[MapRequestPayload]` (CLAUDE.md §5.2), contrôleurs maigres. Le paiement factice et le subscriber `completed.pay` relèvent de l'étape 10 : seul le point d'entrée (redirection) est prévu ici.

Contraintes techniques constatées :

- `#[MapRequestPayload]` lève une `HttpException` (422) dont la cause est une `ValidationFailedException` : le contrôleur ne reçoit jamais un DTO invalide et ne peut donc pas réafficher lui-même le formulaire avec les erreurs.
- Turbo Drive est actif : une soumission de formulaire doit répondre par une redirection (303) ou par un rendu en 4xx/5xx, jamais par un rendu en 200.
- `CartService::lignes()` relit prix et stocks en base, ajuste ou retire les lignes et produit des avertissements : le contenu réel du panier peut changer entre l'affichage du récapitulatif et la validation.

## Décisions

1. **Adresse de livraison = Embeddable `App\Entity\PostalAddress`** (objet valeur, propriétés `readonly`, aucun setter), embarqué dans `Order` sous la propriété `shippingAddress` avec `columnPrefix: 'shipping_'`. Champs : `recipientName` (200), `line1` (255), `line2` (255, facultatif), `postalCode` (20), `city` (100), `countryCode` (`CHAR(2)`, ISO 3166-1 alpha-2). Le constructeur normalise (espaces superflus retirés, code pays et code postal en majuscules, complément vide → `null`). L'adresse est **obligatoire dans le constructeur** : `new Order(User $user, PostalAddress $shippingAddress)` — une commande n'existe jamais sans adresse, et l'adresse n'est jamais modifiée ensuite (même logique de snapshot que `OrderItem`).
2. **Pays livrables = enum `App\Enum\PaysLivraison`** (BackedEnum, valeur = code ISO), une seule source pour la validation (`Choice`), la liste déroulante et la règle de code postal par pays ; libellés fournis par `Symfony\Component\Intl\Countries` (aucun libellé en base, traduction gratuite en en/de/nl). **Pays livré : Belgique seule** (`Belgique = 'BE'`, code postal à 4 chiffres `/^\d{4}$/`), choix de l'utilisateur le 2026-12-04 ; pays par défaut du formulaire : `BE`. Ajouter un pays = ajouter un cas, **sans migration**.
3. **Page unique `/commande`** (GET : récapitulatif du panier + formulaire d'adresse ; POST : validation). La commande n'est créée **qu'à la validation** : aucune commande au statut `cart` n'est persistée par le tunnel (le panier actif reste en session, ADR 0001).
4. **Création atomique** dans `App\Service\CommandeService::passer()` : `EntityManagerInterface::wrapInTransaction()` englobe `new Order(...)`, les `addItem()` (snapshot), l'application de la transition **`checkout` avant le `flush`** (la commande est insérée directement en `pending_payment`) et le `persist`. Le panier de session n'est vidé **qu'après le commit** : en cas d'échec, rien n'est écrit et le panier est intact.
5. **Empreinte du panier** : le récapitulatif embarque un champ caché `empreintePanier` = SHA-256 de la liste triée `uuid:quantité:prixUnitaireEnCentimes`. À la validation, si `CartService::lignes()` a produit des avertissements ou si l'empreinte recalculée diffère (`hash_equals`), la commande est refusée (`PanierModifieException`) et la page est réaffichée en **409** avec les avertissements et l'adresse saisie : le client paie exactement ce qu'il a vu.
6. **Aucune réservation de stock au checkout** : le stock est seulement vérifié (par `CartService`, qui borne les quantités) ; la décrémentation reste à la transition `pay` (étape 10), par requête conditionnelle atomique (ADR 0001 §5). Deux clients peuvent donc atteindre `pending_payment` pour la dernière pièce ; le second paiement échouera à l'étape 10.
7. **Garde de workflow `checkout`** : `App\EventListener\Workflow\CheckoutGuardListener` (`#[AsGuardListener('order_process', 'checkout')]`) bloque la transition si la commande ne contient aucune ligne. L'invariant vit au niveau du workflow et protège aussi le futur back-office et les fixtures.
8. **Erreurs de validation du DTO** : `ValidationCommande` (`final readonly`, champs tous `string`/`?string`) est reçu par `#[MapRequestPayload(acceptFormat: 'form')]`. Un écouteur `App\EventListener\CommandeInvalideListener` (`kernel.exception`), **limité à la route `app_commande_valider`**, intercepte la `ValidationFailedException`, et réaffiche la page `/commande` en **422** avec les erreurs par champ et les valeurs saisies. Les attributs HTML5 (`required`, `maxlength`, `pattern`) reflètent les contraintes pour éviter l'aller-retour dans le cas courant.
9. **CSRF** : jeton `commande` ajouté à `framework.csrf_protection.stateless_token_ids` (même mécanisme que `authenticate`, `logout` et `submit`), champ caché `_csrf_token` avec `data-controller="csrf-protection"`, vérifié par `#[IsCsrfTokenValid('commande', tokenKey: '_csrf_token')]`.
10. **Contrôle d'accès** : `access_control` `^/commande` → `ROLE_USER` (l'anonyme est renvoyé vers la connexion puis ramené sur `/commande` ; le panier de session survit à la connexion) et `#[IsGranted('ROLE_USER')]` sur le contrôleur. Consultation d'une commande : voter `App\Security\Voter\CommandeVoter` (attribut `COMMANDE_VOIR` : propriétaire uniquement), appliqué avec `#[IsGranted(..., statusCode: 404)]` pour ne pas révéler l'existence d'une commande d'autrui. *(Mis à jour le 2026-12-07 : l'étape 10 y a ajouté `COMMANDE_PAYER` — propriétaire et statut `pending_payment` —, voir ADR 0004.)*
11. **Point d'entrée du paiement** *(mis à jour le 2026-12-07 : redirection vers le paiement, voir ADR 0004)* : après `checkout`, `CommandeController::valider()` redirige en **303** vers l'URL renvoyée par `PaiementService::demarrer($commande)`, c'est-à-dire la passerelle active derrière `PaymentGatewayInterface` (page de banque factice `app_paiement_factice` par défaut). La page de récapitulatif `/compte/commandes/{id}` (`app_compte_commande`) reste accessible ; pour une commande `pending_payment`, son bouton « Procéder au paiement » est un formulaire `POST` vers `app_paiement_demarrer` (`PaiementController`, voter `COMMANDE_PAYER`), qui redirige de même vers la passerelle. *Version initiale (étape 9) : redirection 303 vers `/compte/commandes/{id}`, remplacée à l'étape 10.*
12. **Historique « Mes commandes »** : `/compte/commandes` (paginé, 10 par page, plus récentes d'abord, statut `cart` exclu) et extrait des 3 dernières sur `/compte`, via `OrderRepository::paginerPourClient()` (index existant `IDX_order_user_created`).

## Alternatives écartées

| Alternative | Raison du rejet |
| --- | --- |
| Entité `Address` liée à `User` (carnet d'adresses) | Écartée par l'utilisateur (2026-12-02) ; l'Embeddable reste compatible avec un carnet ajouté plus tard (copie au checkout). |
| Colonne `JSON` pour l'adresse | Ni typage, ni contraintes SQL, ni requêtes simples (filtre par pays, back-office). |
| Adresse modifiable (`setShippingAddress()`) ou facultative | Contraire au snapshot ; une commande sans adresse n'a pas de sens après `checkout`. |
| Persister une commande `cart` dès l'entrée dans le tunnel, puis `checkout` | Commandes `cart` orphelines à chaque abandon, double source de vérité avec le panier de session. |
| Tunnel en deux pages (adresse, puis récapitulatif) | Oblige à stocker l'adresse en session entre deux requêtes ; le récapitulatif est déjà affiché à côté du formulaire et la commande créée a sa propre page de récapitulatif. |
| Symfony Form + DTO (comme l'inscription) | Idiomatique en HTML, mais CLAUDE.md §5.2 et la demande imposent `#[MapRequestPayload]` ; l'écouteur ciblé (décision 8) apporte le réaffichage des erreurs. |
| Laisser la 422 par défaut de `#[MapRequestPayload]` (page d'erreur) | Saisie perdue, aucune erreur par champ : inacceptable pour un tunnel de commande. |
| Écouteur générique piloté par une option de route | Plus abstrait pour un seul usage ; à généraliser si un second formulaire `MapRequestPayload` en a besoin. |
| Composant Live pour le formulaire d'adresse | Exige Symfony Form (`ComponentWithFormTrait`) ; complexité sans bénéfice pour un formulaire validé une fois. |
| Réserver le stock au checkout (décrément ou table de réservations) | Stock immobilisé par les commandes abandonnées, nécessiterait une expiration ; la décision ADR 0001 (décrément au paiement) est conservée. |
| Verrou pessimiste (`SELECT … FOR UPDATE`) sur les produits au checkout | Inutile puisque le checkout ne modifie pas le stock ; l'empreinte garantit déjà la cohérence prix/quantités affichés. |
| Pas d'empreinte (on commande l'état courant du panier) | Un changement de prix entre l'affichage et la validation serait facturé sans que le client l'ait vu. |
| Vérifier la propriété dans le contrôleur (`if ($commande->getUser() !== $client)`) | Logique d'autorisation dupliquée (détail, paiement à l'étape 10, annulation) ; le voter est réutilisable et testable seul. |
| Réponse 403 pour la commande d'autrui | Révèle l'existence de l'identifiant ; 404 est plus neutre. |

## Conséquences

- **Migration** : ajout de six colonnes `shipping_*` à `customer_order` (NOT NULL sauf `shipping_line2`). Les commandes de démo existantes reçoivent des chaînes vides : **recharger les fixtures** après migration (`doctrine:fixtures:load -n`). Les tests utilisent les migrations (Foundry `reset.mode: auto`) : la migration doit être exacte.
- **Signature d'`Order` modifiée** : `OrderFactory` (valeur par défaut `shippingAddress`), `AppStory`, `tests/Entity/OrderTest.php` et `tests/Workflow/OrderProcessWorkflowTest.php` doivent fournir une adresse.
- `wrapInTransaction()` ferme l'EntityManager en cas d'exception : aucune lecture Doctrine ne doit suivre un échec dans la même requête (les cas métier attendus — panier vide ou modifié — sont détectés **avant** la transaction).
- Les commandes abandonnées sur la banque factice passent en `cancelled` (« Simuler Abandon », ADR 0004) ; celles que le client quitte sans rien choisir restent en `pending_payment`, une expiration automatique pourra être ajoutée plus tard (commande console + `cancel`, hors périmètre de l'ADR 0004).
- Étape 10 *(réalisée, mis à jour le 2026-12-07 : redirection vers le paiement, voir ADR 0004)* : la garde « stock suffisant » est sur `pay` ; le voter a reçu `COMMANDE_PAYER` ; `CommandeController::valider()` redirige vers `PaiementService::demarrer()`.
- Étape 11 (EasyAdmin) : l'adresse s'affiche en lecture seule, jamais modifiable.
- `workflow:dump order_process` est inchangé (une garde n'ajoute ni place ni transition).

## Questions tranchées par l'utilisateur (2026-12-04)

1. **Pays livrés** : **Belgique seule** (code postal à 4 chiffres). Les langues prévues (en, de, nl) pourront suggérer d'autres pays plus tard : ajout d'un cas dans `PaysLivraison` et de sa règle de code postal, sans migration.
2. **Téléphone du destinataire** : non modélisé, pas de champ.
3. **Bouton et CGV** : libellé « Commander avec obligation de paiement » ; pas de case CGV pour l'instant (à ajouter quand une page de CGV existera).

## Note du 2026-12-26 : plafonds de commande

La préproduction est ouverte à tous avec le paiement factice : sans plafond, un seul compte pouvait vider le stock en moins d'une heure.

- **20 unités au plus par commande**, tous produits confondus (`CommandeService::UNITES_MAX_PAR_COMMANDE`), en plus du plafond de 10 par ligne. Le contrôle de référence est dans `CommandeService::passer()` (réponse 422, panier intact, aucune quantité réduite d'office) ; le panier et la page de commande annoncent le dépassement et désactivent le bouton.
- **Limiteurs** : `commande` (10 par heure et par compte, existant), `commande_jour` (10 par jour et par compte) et `commande_jour_ip` (100 par jour et par IP, `CleLimiteur`, large pour une classe qui partage une adresse). Dépassement : message flash et redirection vers le panier, comme pour la limite horaire.
- Chaque tentative qui atteint `passer()` consomme un jeton, même refusée ensuite (comportement déjà en place pour la limite horaire). Les limites par compte sont vérifiées avant celle par IP.


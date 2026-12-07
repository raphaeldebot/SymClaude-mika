# 0004 — Paiement factice, transition `pay` atomique et email de confirmation en outbox

- **Date :** 2026-12-04
- **Statut :** accepté (conception ; implémentation à l'étape 10 par `dev-symfony`, migration par `migrations`, service `worker` par `devops`, tests par `testeur`, audit par `auditeur-securite`)
- **Détail du schéma :** [database-schema.md](../database-schema.md)
- **S'appuie sur :** [ADR 0001](0001-modele-de-donnees.md) (stock, décrément conditionnel), [ADR 0002](0002-workflow-order-process-sur-enum.md) (workflow), [ADR 0003](0003-tunnel-de-commande.md) (tunnel, voter, point d'entrée du paiement)

## Contexte

L'étape 10 de `PLAN.md` branche le paiement simulé sur la commande créée à l'étape 9 (statut `pending_payment`). Règles imposées (CLAUDE.md §4.3 et §4.4, cahier des charges) :

- un écran de passerelle factice à 3 boutons : *Succès* → transition `pay` ; *Échec / fonds insuffisants* → retour avec message flash ; *Abandon* → transition `cancel` ;
- la logique derrière `PaymentGatewayInterface`, pour passer plus tard à Stripe en mode test (composant `Webhook`) **sans toucher aux contrôleurs** ;
- la décrémentation du stock et l'email de confirmation (visible dans Mailpit) déclenchés par un `EventSubscriber` sur `workflow.order_process.completed.pay` ;
- aucune survente ; statut modifié uniquement par le workflow.

Décisions déjà prises (non rouvertes) : pas de remise en stock automatique au `refund`, prix TTC sans frais de port, compte obligatoire, Belgique seule.

Constats techniques (sources installées, Symfony 7.4, Doctrine ORM 3.8 / DBAL 4) :

- `Workflow::apply()` déclenche, **dans le même appel**, `guard` → `leave` → `transition` → `enter` → écriture du marking → `entered` → `completed` → `announce`. Une exception levée par un écouteur de `completed` remonte de `apply()` ; le marking est déjà modifié **en mémoire** mais rien n'est écrit tant que le `flush` n'a pas eu lieu.
- Le contexte `Workflow::DISABLE_COMPLETED_EVENT` (`workflow_disable_completed_event`) passé à `apply()` supprime les événements `completed` de cet appel.
- `SendEmailMessage` est routé vers le transport `async` (`doctrine://default?auto_setup=0`). Ce transport écrit dans `messenger_messages` **par la connexion DBAL `default`**, celle de l'EntityManager : l'insertion fait partie de la transaction en cours.
- `Mailer::send()` avec un bus **ne rend pas** le `TemplatedEmail` : le rendu Twig a lieu dans le worker, au moment de l'envoi SMTP. Le contexte du gabarit est donc sérialisé.
- Aucun worker Messenger ne tourne aujourd'hui : sans `messenger:consume`, un email routé en `async` n'atteint jamais Mailpit.
- `EntityManager::refresh($entite, LockMode::PESSIMISTIC_WRITE)` relit la ligne par `SELECT … FOR UPDATE` (alors que `find()` avec verrou sur une entité déjà chargée verrouille sans relire).
- Le panier de session est vidé après le `checkout` (ADR 0003) : la page `/commande` n'est plus accessible pour cette commande (redirection vers `/panier`).

## Décisions

1. **Abstraction de passerelle** — `App\Payment\PaymentGatewayInterface` ne porte que le démarrage du paiement :
   `public function demarrerPaiement(Order $commande): string` (URL où rediriger le client). La **confirmation** n'est pas une méthode de l'interface : c'est un flux entrant (bouton de la banque factice aujourd'hui, webhook Stripe demain) qui aboutit toujours au même service applicatif, `App\Service\PaiementService::confirmer()`. L'implémentation active est choisie par un **alias** dans `config/services.yaml` (`PaymentGatewayInterface` → `FakePaymentGateway`) : passer à Stripe = ajouter `StripePaymentGateway` + un consommateur de webhook (`#[AsRemoteEventConsumer]`) qui appelle `PaiementService::confirmer()`, et changer l'alias. Les contrôleurs n'appellent que `PaiementService`.
2. **`FakePaymentGateway`** — `demarrerPaiement()` renvoie l'URL interne de la page de banque factice (`app_paiement_factice`), sans effet de bord ; `nouvelleReference()` fabrique une référence de transaction `FAKE-` + 16 caractères hexadécimaux aléatoires.
3. **`FakePaymentController` = la banque factice** (côté « externe ») : `GET /paiement-factice/{id}` (écran) et trois `POST` (`/succes`, `/echec`, `/abandon`). Il répond **404 si la passerelle active n'est pas `FakePaymentGateway`** : une fois Stripe branché, personne ne peut marquer une commande payée par ce chemin. L'écran ne contient **aucun champ de carte** (un utilisateur pourrait y taper un vrai numéro) et affiche clairement « simulation, aucun paiement réel ».
4. **Point d'entrée gateway-agnostique** — `PaiementController` : `POST /compte/commandes/{id}/paiement` (`app_paiement_demarrer`) appelle `PaiementService::demarrer()` et redirige (303) vers l'URL renvoyée. C'est un `POST` car une vraie passerelle crée une session de paiement (effet de bord). `CommandeController::valider()` redirige désormais (303) vers `PaiementService::demarrer($commande)` au lieu de la page de la commande. Le bouton « Procéder au paiement » de `/compte/commandes/{id}` devient un formulaire `POST` vers `app_paiement_demarrer`.
5. **Contrôle d'accès** — `CommandeVoter::PAYER = 'COMMANDE_PAYER'` : propriétaire **et** statut `pending_payment`. Appliqué par `#[IsGranted(CommandeVoter::PAYER, subject: 'commande', statusCode: 404)]` sur les quatre actions de `FakePaymentController` et sur `app_paiement_demarrer` (une commande d'autrui, inconnue, payée ou annulée répond 404). `access_control` : `^/paiement-factice` → `ROLE_USER`. Le gabarit utilise `is_granted('COMMANDE_PAYER', commande)` pour afficher le bouton.
6. **CSRF sans état** — identifiants `paiement` (démarrage) et `paiement_factice` (3 boutons) ajoutés à `framework.csrf_protection.stateless_token_ids` ; champ `_csrf_token` avec `data-controller="csrf-protection"`, vérifié par `#[IsCsrfTokenValid(..., tokenKey: '_csrf_token')]` (même mécanisme que `commande`).
7. **Données de paiement sur `Order`** — deux colonnes : `paymentReference` (`VARCHAR(100)`, nullable, **unique**) et `paidAt` (`DATETIME`, nullable). Elles sont écrites par `Order::recordPayment(string $reference): void`, qui exige le statut `pending_payment` et une référence encore vide (sinon `\LogicException`), puis fixe `paidAt`. `recordPayment()` ne touche **pas** au statut. Invariant : une commande `paid`, `shipped` ou `refunded` a une référence et une date de paiement. L'unicité empêche qu'une même transaction de passerelle paie deux commandes et sert l'idempotence des webhooks.
8. **Confirmation atomique** — `PaiementService::confirmer(Order $commande, string $reference)` exécute **dans une seule transaction** (`wrapInTransaction`) :
   1. `refresh($commande, LockMode::PESSIMISTIC_WRITE)` : sérialise double clic, rejeu de webhook et conflit `pay`/`cancel` sur la même commande ;
   2. si la commande est déjà `paid` avec **la même** référence → rien (rejeu idempotent) ; si elle n'est plus `pending_payment` → `PaiementImpossibleException` ;
   3. `buildTransitionBlockerList($commande, 'pay')` : si la garde bloque → `PaiementImpossibleException` (premier message de blocage) ;
   4. `$commande->recordPayment($reference)` puis `apply($commande, 'pay')` ;
   5. le `flush` et le `COMMIT` de `wrapInTransaction`.
   Une `StockInsuffisantException` levée pendant `apply()` est convertie en `PaiementImpossibleException` **après** le rollback. Le contrôleur n'attrape que `PaiementImpossibleException` (message flash) ; l'EntityManager étant fermé après un échec, il se contente de rediriger.
9. **Garde de workflow `pay`** — `App\EventListener\Workflow\PayGuardListener` (`#[AsGuardListener('order_process', 'pay')]`) : bloque si une ligne n'a plus de produit (`article_indisponible`) ou si `stock < quantité` (`stock_insuffisant`). C'est un **contrôle de lecture** (message clair, `can()` exact dans les cas courants, protège back-office et fixtures) ; il ne protège **pas** d'une course. Un produit désactivé depuis le checkout reste payable s'il a du stock (le client s'était engagé).
10. **Décrémentation du stock dans le subscriber `completed.pay`** (imposé par CLAUDE.md, retenu) — `App\EventSubscriber\CommandePayeeSubscriber` écoute `workflow.order_process.completed.pay` avec deux méthodes ordonnées par priorité : `decrementerStock` (priorité 10) puis `envoyerConfirmation` (priorité -10).
    - `decrementerStock` **exige une transaction active** (`Connection::isTransactionActive()`, sinon `\LogicException`) : statut, stock et email ne peuvent être validés séparément.
    - Pour chaque ligne, **triée par identifiant de produit** (ordre de verrouillage constant, pas d'interblocage entre deux paiements croisés), `ProductRepository::decrementerStock(Uuid $id, int $quantite): bool` exécute la requête conditionnelle `UPDATE product SET stock = stock - :q WHERE id = :id AND stock >= :q` (DQL de masse) ; 0 ligne affectée → `StockInsuffisantException` → rollback de **tout** (statut, autres lignes, email). C'est cette requête, et non la garde, qui empêche la survente.
    - Jamais de `setStock($produit->getStock() - $q)` (lecture-modification-écriture : mise à jour perdue).
11. **Email de confirmation en outbox transactionnelle** — `envoyerConfirmation` construit le message par `App\Mail\ConfirmationCommandeEmail::creer(Order): TemplatedEmail` (gabarits `templates/emails/confirmation_commande.html.twig` et `.txt.twig`, en français) et appelle `MailerInterface::send()`. `SendEmailMessage` reste routé vers `async` (`doctrine://default`) : l'email est **inséré dans `messenger_messages` dans la transaction du paiement**.
    - Paiement annulé (stock, verrou, erreur SQL) → la ligne de file disparaît avec le rollback : **aucune confirmation sans paiement**.
    - Paiement validé → le message est en file : **aucun paiement sans confirmation en attente**.
    - Échec SMTP ou erreur de gabarit → dans le **worker**, après le commit : 3 nouvelles tentatives (stratégie existante), puis transport `failed` (`messenger:failed:show` / `retry`). **Le paiement n'est jamais annulé par un email.**
    - Le contexte du gabarit ne contient **que des scalaires et des tableaux** (prénom, date formatée, référence, lignes, total en centimes, adresse, URL absolue de la commande générée dans le subscriber) : aucune entité sérialisée dans la file.
    - Un service **`worker`** est ajouté à `compose.yaml` (`messenger:consume async`) pour que l'email arrive dans Mailpit sans action manuelle.
12. **Échec / fonds insuffisants** — aucune transition (ADR 0002) ; `PaiementService::signalerEchec()` journalise ; message flash d'erreur et retour (303) sur la **page de la commande** `/compte/commandes/{id}`, qui joue le rôle de « checkout » de cette commande (le panier étant vidé, `/commande` n'est plus pertinent) et propose de réessayer.
13. **Abandon** — `PaiementService::abandonner()` : même verrou, transition `cancel` (rejeu sur une commande déjà annulée : sans effet), flash et retour sur la page de la commande. Le stock n'est pas touché (rien n'était réservé, ADR 0003) ; le panier n'est pas restauré.
14. **Fixtures sans effets de bord** — les commandes de démo représentent un **historique** : `OrderFactory::avecLignes()` applique ses transitions avec le contexte `[Workflow::DISABLE_COMPLETED_EVENT => true]` et appelle `recordPayment('DEMO-…')` avant `pay`. Recharger les fixtures ne décrémente donc aucun stock (les stocks de `AppStory` sont les stocks **actuels**) et ne met aucun email en file. Un test d'architecture interdit `DISABLE_COMPLETED_EVENT` dans `src/` hors de `src/Factory/OrderFactory.php`.
15. **Commandes abandonnées sans action** (onglet fermé) : hors périmètre. Elles restent en `pending_payment`, sans conséquence sur le stock (aucune réservation). Une commande console d'expiration (`cancel` après un délai, éventuellement planifiée par Scheduler) pourra être ajoutée plus tard.

## Alternatives écartées

| Alternative | Raison du rejet |
| --- | --- |
| Décrémenter le stock dans une garde ou dans `entered.pay` plutôt que `completed.pay` | Même appel synchrone, donc même cohérence transactionnelle ; `completed.pay` est imposé par CLAUDE.md. Une garde ne doit pas avoir d'effet de bord (elle est aussi évaluée par `can()` et `workflow_can()` dans les gabarits). |
| Garde seule, sans `UPDATE` conditionnel | Lecture puis écriture séparées : deux paiements concurrents de la dernière pièce passent tous deux la garde (survente). |
| `SELECT … FOR UPDATE` sur chaque produit puis `setStock()` | Deux allers-retours par ligne et une entité modifiée à flusher ; l'`UPDATE` conditionnel est atomique en une requête et suffit. |
| Laisser le subscriber ouvrir sa propre transaction (savepoint) | Le stock serait cohérent ligne à ligne, mais statut et stock pourraient être validés séparément (stock décrémenté, puis `flush` du statut en échec). On impose plutôt la transaction de `PaiementService` (échec immédiat sinon). |
| Envoyer l'email de façon synchrone dans le subscriber | Appel SMTP dans une transaction qui tient des verrous ; email envoyé puis paiement annulé (fausse confirmation) ; ou échec SMTP qui annule un paiement. |
| Envoi après commit par un tampon maison (écouteur `kernel.terminate` ou `postFlush`) | Code ad hoc, aucune nouvelle tentative en cas d'échec SMTP, email perdu si le processus s'arrête. L'outbox Messenger/Doctrine est native, rejouable et testable. |
| Router `SendEmailMessage` en `sync` en dev pour éviter le worker | Retombe dans l'envoi synchrone dans la transaction (ligne précédente). |
| Transport Messenger Redis ou AMQP | Perd la propriété d'outbox (l'email partirait même si la transaction est annulée). À reconsidérer seulement avec un outbox explicite. |
| Drapeau maison `notifier_client` dans le contexte de `pay` | Interrupteur métier dans le code de production ; `DISABLE_COMPLETED_EVENT` est natif et neutralise aussi les futurs effets de `completed.ship`. |
| Laisser les fixtures déclencher les effets (stock décrémenté, emails) | Emails à chaque rechargement (Mailpit encombré), stocks de démo différents des valeurs écrites dans `AppStory`. |
| Garde de `pay` exigeant une référence de paiement | Rend `can('pay')` faux tant que le paiement n'est pas enregistré, donc inutilisable pour vérifier le stock avant de rediriger vers la passerelle ; l'invariant est tenu par `PaiementService` (seul appelant en production), `recordPayment()` et des tests. |
| Méthode `confirmer()` dans `PaymentGatewayInterface` | Avec Stripe, la confirmation arrive par webhook, pas par un appel de l'application ; et une passerelle appelant `PaiementService` qui dépend de la passerelle crée un cycle d'injection. |
| Lien `GET` vers la passerelle sur la page de commande | Une vraie passerelle crée une session à chaque affichage ; `POST` + CSRF. |
| Rediriger « Échec » vers `/commande` (checkout) | Le panier est vidé après le checkout : `/commande` renverrait vers `/panier` (« panier vide ») ; recréer le panier ferait une seconde commande. |
| Réponse 403 ou redirection pour une commande non payable | 404, comme `COMMANDE_VOIR` (ADR 0003), ne révèle pas l'existence ni l'état d'une commande d'autrui. |
| Champs de carte bancaire factices sur l'écran de simulation | Risque de saisie de vraies données de carte ; aucune valeur pédagogique. |

## Conséquences

- **Migration** : `customer_order` reçoit `payment_reference VARCHAR(100) DEFAULT NULL`, `paid_at DATETIME DEFAULT NULL` et l'index unique `UNIQ_order_payment_reference`. Les commandes de démo payées existantes n'ont pas de référence : **recharger les fixtures**.
- **Infrastructure** : sixième service Docker `worker` (même image que `php`) ; après une modification de code ou de gabarit d'email, le redémarrer (`docker compose restart worker`). `DEFAULT_URI` doit valoir `http://localhost:8000` en dev (URL absolues hors requête HTTP). En test : `framework.mailer.dsn: 'null://null'` (aucun envoi vers Mailpit depuis PHPUnit, la variable `MAILER_DSN` du conteneur l'emporterait sinon).
- **Tests** : un email en file n'est pas rendu (`assertQueuedEmailCount`, destinataire, sujet et contexte seulement) ; le contenu se teste en rendant `ConfirmationCommandeEmail` avec le service `twig.mime_body_renderer`. Tout test qui applique `pay` hors de `PaiementService` doit passer `DISABLE_COMPLETED_EVENT` (sinon `\LogicException` : pas de transaction).
- **Garde-fous** : test d'architecture (`DISABLE_COMPLETED_EVENT` réservé à `OrderFactory`, `recordPayment(` réservé à `PaiementService` et `OrderFactory`) ; test de configuration vérifiant que le transport `async` est un transport Doctrine (propriété d'outbox).
- **Étape 11 (EasyAdmin)** : l'édition du stock par formulaire est une lecture-modification-écriture qui peut écraser une décrémentation concurrente ; prévoir une action d'ajustement relatif (`stock = stock + :delta`) ou un verrou optimiste (`#[ORM\Version]`) sur `Product`. `paymentReference` et `paidAt` en lecture seule. Une éventuelle action « payer » manuelle passera par `PaiementService::confirmer()` (référence `MANUEL-…`).
- **Stripe (plus tard)** : le paiement est capturé **avant** la confirmation ; un stock épuisé entre-temps impose soit une capture différée (autorisation puis capture), soit un remboursement automatique. Les formulaires qui mènent à une passerelle externe devront porter `data-turbo="false"` (Turbo ne suit pas une redirection 303 vers un autre domaine). Le consommateur de webhook appelle `PaiementService::confirmer()` (idempotent grâce à la référence unique).
- `workflow:dump order_process` est inchangé (une garde n'ajoute ni place ni transition).
- Le point ouvert de `MEMORY.md` « Fixtures et subscriber `completed.pay` » est résolu par la décision 14.

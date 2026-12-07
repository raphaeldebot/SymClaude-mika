# Étape 10 — Paiement factice, effets de `pay` et durcissement

- **Date** : 2026-12-07 12:30
- **Branche** : feature/14-paiement

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | orchestration, relance de la stack (`DB_PORT=3307`, service `worker`), mise à jour de `PLAN.md` et de la mémoire, rédaction de la fiche |
| dev-symfony | sonnet (Sonnet 5.5) | implémentation de l'ADR 0004 (passerelle, `PaiementService`, contrôleurs, voter, subscriber, garde, email en outbox, migration, tests) |
| verificateur | haiku (Haiku 5.5) | lints, schéma, suite complète : OK, 150 tests |
| auditeur-securite | opus (Opus 5.5) | audit : 0 critique, 0 haute, 1 moyenne (banque factice active partout), 4 basses |
| dev-symfony | sonnet (Sonnet 5.5) | correctifs M1 (interrupteur `PAIEMENT_FACTICE_AUTORISE`), B3 (`RetryableException`), B4 (ports liés à 127.0.0.1, `-vv` retiré), tests |
| verificateur | haiku (Haiku 5.5) | lints, schéma, suite complète : OK, 152 tests, 513 assertions ; worker démarré sans erreur |
| debogueur | opus (Opus 5.5) | « panier vide » malgré compteur à 1 chez un visiteur anonyme : course au premier ajout (cookie de session créé par la réponse Live), aggravée par la lenteur de dev (10-18 s) ; garde JS + 2 tests de non-régression |

**Échecs et reprises** : un cache de test corrompu (`var/cache/test`) a fait échouer un lancement ; réglé par `rm -rf var/cache/test`. Un test du correctif M1 a été corrigé par l'agent avant le verdict final.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0004-paiement-factice-et-effets-de-pay.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `src/Payment/PaymentGatewayInterface.php` — créé
- `src/Payment/FakePaymentGateway.php` — créé
- `src/Service/PaiementService.php` — créé
- `src/Controller/FakePaymentController.php` — créé
- `src/Controller/PaiementController.php` — créé
- `src/Controller/CommandeController.php` — modifié
- `src/EventSubscriber/CommandePayeeSubscriber.php` — créé
- `src/EventListener/Workflow/PayGuardListener.php` — créé
- `src/Mail/ConfirmationCommandeEmail.php` — créé
- `src/Exception/PaiementImpossibleException.php` — créé
- `src/Exception/StockInsuffisantException.php` — créé
- `src/Security/Voter/CommandeVoter.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `migrations/Version20261207102912.php` — créé
- `config/services.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `config/packages/csrf.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/mailer.yaml` — modifié
- `.env` — modifié
- `.env.dev` — modifié
- `.env.test` — modifié
- `compose.yaml` — modifié
- `templates/paiement/factice.html.twig` — créé
- `templates/emails/confirmation_commande.html.twig` — créé
- `templates/emails/confirmation_commande.txt.twig` — créé
- `templates/compte/commande.html.twig` — modifié
- `assets/styles/composants.css` — modifié
- `tests/Service/PaiementServiceTest.php` — créé
- `tests/Controller/PaiementControllerTest.php` — créé
- `tests/Architecture/PaiementGardeFousTest.php` — créé
- `tests/Entity/OrderTest.php` — modifié
- `tests/Workflow/OrderProcessWorkflowTest.php` — modifié
- `tests/Controller/CommandeControllerTest.php` — modifié
- `assets/lib/attente_requetes_live.js` — créé
- `assets/app.js` — modifié
- `tests/Controller/PanierControllerTest.php` — modifié
- `PLAN.md` — modifié (étape 10 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `PaymentGatewayInterface` + `FakePaymentGateway` ; écran de banque factice avec 3 boutons (succès, échec, abandon), CSRF sur tous les POST.
- `PaiementService::confirmer()` : transaction, verrou `PESSIMISTIC_WRITE`, idempotence par `paymentReference` unique, puis transition `pay`.
- `CommandePayeeSubscriber` (`completed.pay`) : décrémentation du stock anti-survente (`UPDATE … WHERE stock >= :q`) et email de confirmation en outbox Messenger/Doctrine ; service `worker` ajouté à `compose.yaml`.
- Voter `COMMANDE_PAYER` (404 pour autrui), garde `pay` (produit supprimé / stock), fixtures sans effets de bord.
- Durcissement après audit : interrupteur `PAIEMENT_FACTICE_AUTORISE` (faux par défaut, vrai en dev/test), erreurs de verrou converties en « réessayez », ports Docker de dev liés à 127.0.0.1.

## Raison

Étape 10 de `PLAN.md` : paiement simulé atomique et sans survente, derrière une interface remplaçable par Stripe sans toucher aux contrôleurs.

## Vérification

`verificateur` : OK (lint:container, lint:twig, lint:yaml, schema:validate, 152 tests, 513 assertions). Non vérifié : l'envoi réel de l'email dans Mailpit (test manuel à faire dans le navigateur).

## Mémoire

`.claude/MEMORY.md` mis à jour (point de reprise, points ouverts).

## Message de commit proposé

```
feat: paiement factice, transition pay atomique, stock anti-survente et email de confirmation en outbox
```

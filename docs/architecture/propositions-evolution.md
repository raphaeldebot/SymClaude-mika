# Propositions d'évolution

- **Date :** 2026-12-08
- **Statut :** propositions. **Aucune de ces fonctionnalités n'est implémentée.** Elles attendent une décision de l'utilisateur, puis un ADR de `architecte` quand elles touchent au modèle de données.
- **Références :** [schéma de la base](database-schema.md), [ADR 0001](decisions/0001-modele-de-donnees.md) (aucun champ de caractéristiques décidé), [ADR 0005](decisions/0005-back-office-easyadmin.md) (utilisateurs sans mot de passe modifiable en back-office), [ADR 0006](decisions/0006-identite-visuelle-sylphea.md).

## État actuel (vérifié dans le code)

| Sujet | Situation |
| --- | --- |
| Entité `User` | `id` UUIDv7, `email` unique, `roles`, `password` (hash), `firstName`, `lastName`, `createdAt`. **Aucun champ de vérification d'email.** |
| Entité `Product` | `name`, `description`, `priceInCents`, `stock`, `active`, `imageFilename`, `category`. **Aucune caractéristique** (tonalité, matériau, nombre de trous, niveau absents). |
| Catalogue | `App\Dto\CatalogueQuery` : recherche `q`, `page`, `tri` (`App\Enum\TriCatalogue` : `nouveautes`, `prix-croissant`, `prix-decroissant`, `nom`), `enStock`. **Pas de filtre de prix.** Valeur inconnue = 404. |
| Panier | Session, paires `[uuid => quantité]` (`CartService`, clé `panier`). |
| Favoris, comparateur, guide | Absents. |
| Mot de passe oublié | **Absent.** Le back-office ne modifie pas les mots de passe (ADR 0005) : un client qui perd son mot de passe n'a aujourd'hui aucun recours. |
| Vérification d'email | **Absente.** L'email de confirmation de commande est envoyé à `Order.customerEmail`, sans contrôle de propriété. |
| Limiteurs (`config/packages/framework.yaml`) | `inscription` (30/h), `inscription_invalide` (120/h), `commande` (10/h par compte), `commande_jour` (10/jour par compte), `commande_jour_ip` (100/jour par IP), `recherche` (300/min), tous `sliding_window`. Login : `login_throttling` (5 tentatives / 15 min). |
| Sécurité de session | `User::__serialize()` remplace le hash par son CRC32C : un changement de mot de passe invalide les sessions existantes. `remember_me` signe `password` et `email` : le cookie est invalidé de la même façon. |
| Courriels | `MAILER_DSN` ; Mailpit en dev (`http://localhost:8025`) ; envoi différé par la file Messenger (outbox Doctrine, service `worker`). |

## Règles transverses

- Toute nouvelle entité a un identifiant **UUIDv7** (`Uuid::v7()` dans le constructeur). Une clé composite sans `id` (ex. table de jointure `favorite`) s'écarte de la règle « UUIDv7 partout » de l'ADR 0001 : à valider par `architecte` si on la retient.
- Montants : **centimes en `int`**, jamais de `float`. Une saisie en euros est convertie en centimes entiers.
- Aucun libellé traduisible en base (ADR 0001, §11) : textes en Twig ou dans `translations/`.
- Les filtres et tris ne lisent **jamais** une information dans le nom d'un produit (« Ocarina alto 12 trous »). Ce serait fragile, non traduisible et faux dès qu'un nom est mal rédigé.
- Toute interaction dynamique passe par un `#[AsLiveComponent]` (CLAUDE.md §4.2), pas par un `fetch()` manuel.
- Migrations uniquement (`make:migration`, `doctrine:migrations:migrate -n`), aucun `schema:update`.
- Estimations d'effort : **S** = petit lot, un ou deux fichiers et des tests ; **M** = plusieurs couches (entité, service, contrôleur, gabarit, tests) ; **L** = plusieurs étapes et une décision d'architecture préalable. Ce sont des ordres de grandeur, non des engagements.
- Pipeline d'implémentation usuel (CLAUDE.md §6) : `architecte` (si ADR) → `dev-symfony` → `migrations` → `testeur` → `verificateur`.

---

## 1. Favoris

**Objectif.** Un client connecté marque des produits (bouton cœur sur les cartes et la fiche produit) et les retrouve sur une page « Mes favoris » dans son espace compte.

**Bénéfice.** Retour des collectionneurs qui suivent des modèles ; pas d'impact sur le tunnel de commande.

**Contraintes techniques.**
- Compte requis. Les favoris anonymes en session supposeraient une fusion au moment de la connexion : écartée sauf demande explicite.
- Bouton : `#[AsLiveComponent]` calqué sur `AddToCartButtonComponent`.
- La page `/compte/favoris` tombe déjà sous `^/compte` (`ROLE_USER`, `security.yaml`).
- Produits désactivés (`active = false`) : masqués de la liste, sans être supprimés des favoris.

**Modèle de données.** Entité `Favorite`, table `favorite` :

| Colonne | Type SQL | Null | Remarque |
| --- | --- | --- | --- |
| `id` | `BINARY(16)` PK | non | UUIDv7. |
| `user_id` | `BINARY(16)` FK | non | `ON DELETE CASCADE` : un favori n'a pas de valeur comptable. |
| `product_id` | `BINARY(16)` FK | non | `ON DELETE CASCADE`. |
| `created_at` | `DATETIME` | non | Constructeur. |

Contrainte `UNIQUE (user_id, product_id)`. Index `(user_id, created_at)` pour la liste.

**Migration.** Additive : `CREATE TABLE favorite`. Aucune donnée existante touchée.

**Sécurité.**
- L'identité vient toujours de l'utilisateur connecté, jamais d'un identifiant d'utilisateur reçu dans la requête.
- L'action Live vérifie que le produit existe et est actif (pas de favori sur un produit inexistant).
- Le contrôle est fait côté serveur, pas seulement en masquant le bouton.

**Effort.** S.

**Dépendances Composer.** Aucune.

**Risques.** Faibles. Divergence d'état entre plusieurs onglets (Turbo) ; compteur affiché à rafraîchir.

**Tests à prévoir.**
- Doublon ignoré (unicité).
- Un utilisateur ne voit et ne modifie que ses favoris.
- Produit inactif masqué de la liste, conservé en base.
- Suppression d'un produit supprime ses favoris.
- Anonyme redirigé vers la connexion.
- Action Live (ajout, retrait) avec un produit inexistant refusée.

**Décision attendue.**
1. Favoris réservés aux comptes connectés (recommandé) ou aussi en session pour les visiteurs ?
2. Produits désactivés : masqués ou affichés « indisponible » dans la liste ?

---

## 2. Comparateur d'instruments

**Objectif.** Une page `/comparateur` affiche 2 à 4 produits côte à côte (nom, catégorie, prix, disponibilité, description).

**Bénéfice.** Aide au choix entre deux modèles proches. Sa valeur réelle dépend des caractéristiques : sans elles, il ne compare que le prix, le stock et la catégorie.

**Contraintes techniques.**
- Sélection stockée en session, sur le modèle du panier : uniquement une liste d'UUID, sous une clé dédiée. Nombre maximal fixé (2 à 4 à décider).
- Un UUID invalide est ignoré ; un produit désactivé ou supprimé est retiré à l'affichage, sans erreur.
- Ajout et retrait via `#[AsLiveComponent]`.
- Affichage en tableau : en-têtes `th scope="col"`, défilement horizontal sur mobile.

**Modèle de données.** Aucun (session).

**Migration.** Aucune.

**Sécurité.** Pas de donnée personnelle. Taille de la session bornée par le nombre maximal. Produits inactifs jamais affichés.

**Effort.** S sans caractéristiques ; M une fois les caractéristiques disponibles (proposition 4).

**Dépendances Composer.** Aucune.

**Risques.**
- Intérêt limité sans caractéristiques : risque de livrer une page peu utile.
- Tableau peu lisible sur petit écran.
- Redondance avec la fiche produit.

**Tests à prévoir.**
- Nombre maximal respecté.
- Ordre d'ajout conservé.
- UUID invalide et produit inactif ignorés.
- Page vide : message et lien vers le catalogue.
- Accessibilité du tableau (en-têtes, libellés).

**Décision attendue.**
1. Nombre maximal de produits comparés (2, 3 ou 4).
2. Lancer le comparateur maintenant (version minimale) ou après les caractéristiques (recommandé pour sa valeur) ?

---

## 3. Guide de choix (débutants et collectionneurs)

**Objectif.** Une page éditoriale « Bien choisir son instrument » et, éventuellement, un questionnaire court (usage, niveau, budget, catégorie) qui oriente vers des produits.

**Bénéfice.** Réduit l'hésitation des débutants ; renforce l'identité « Sylphéa » (ADR 0006) ; sert de porte d'entrée vers le catalogue.

**Contraintes techniques.**
- Textes éditoriaux en Twig ou dans `translations/` : jamais en base (ADR 0001, §11), pour la traduction future (anglais, allemand, néerlandais).
- Questionnaire : `#[AsLiveComponent]`, sans persistance des réponses.
- Recommandations possibles **sans** caractéristiques : par catégorie (Ocarina, Pipeau) et par tranche de prix. Des critères plus fins (tonalité, niveau) exigent la proposition 4.
- Aucune affirmation technique sur les instruments qui ne soit validée par l'utilisateur.

**Modèle de données.** Aucun.

**Migration.** Aucune.

**Sécurité.** Pas de saisie stockée. Les réponses sont des valeurs fermées (liste blanche), jamais réinjectées dans une requête sans contrôle.

**Effort.** S pour une page statique ; M pour le questionnaire et ses règles de recommandation.

**Dépendances Composer.** Aucune.

**Risques.**
- Contenu inexact ou promesses commerciales non tenues : rédaction et validation par l'utilisateur.
- Règles de recommandation codées en dur : à maintenir quand le catalogue change.
- Redondance avec les collections de l'accueil.

**Tests à prévoir.**
- Pages du guide : statut 200 et `lint:twig`.
- Questionnaire : chaque combinaison de réponses ; aucun produit correspondant → message.
- Réponse hors liste blanche refusée.
- Vérifier qu'aucune chaîne éditoriale n'est stockée en base.

**Décision attendue.**
1. Page seule, questionnaire, ou les deux ?
2. Questions retenues et réponses possibles.
3. Qui rédige les textes (l'utilisateur ou un rédacteur à fournir).

---

## 4. Filtres : tonalité, matériau, nombre de trous, niveau, prix

### 4a. Filtre de prix (faisable sans migration)

**Objectif.** Filtrer le catalogue par tranche de prix (`prixMin`, `prixMax`, saisis en euros).

**Bénéfice.** Filtre le plus utile et le moins coûteux ; le tri par prix existe déjà.

**Contraintes techniques.**
- Conversion en centimes entiers, validée (`PositiveOrZero`, borne haute `10 000 000` centimes comme `Product`, `prixMin ≤ prixMax`).
- Valeurs invalides : 404, comme un tri inconnu dans `CatalogueQuery`.
- `CatalogueQuery::estFiltre()` doit tenir compte du filtre.
- Index `(is_active, price_in_cents)` seulement si les mesures de performance le justifient (`EXPLAIN`).

**Modèle de données.** Aucun changement.

**Migration.** Aucune, ou un index optionnel (additif).

**Sécurité.** Paramètres liés par Doctrine, jamais concaténés.

**Effort.** S.

**Dépendances Composer.** Aucune.

**Risques.** Faibles. Pagination à conserver avec le filtre dans l'URL.

**Tests à prévoir.** Bornes incluses ; `prixMin > prixMax` rejeté ; valeur non numérique rejetée (404) ; combinaison avec tri, recherche et « en stock » ; pagination conservée.

**Décision attendue.** Saisie libre ou tranches prédéfinies (ex. « moins de 50 € ») ?

### 4b. Caractéristiques (tonalité, matériau, nombre de trous, niveau)

**Constat.** L'ADR 0001 (§5) n'a rien décidé : ces caractéristiques dépendent de chaque catégorie et relèvent d'une **décision métier** de l'utilisateur, à prendre avant toute modélisation. Elles **ne doivent jamais être extraites du nom des produits.**

**Objectif.** Filtrer et comparer le catalogue selon des caractéristiques structurées.

**Bénéfice.** Forte valeur pour les collectionneurs ; alimente le comparateur (proposition 2) et le guide (proposition 3).

**Options de modélisation.**

| Option | Principe | Avantages | Inconvénients | Effort |
| --- | --- | --- | --- | --- |
| A. Colonnes typées sur `product` | Colonnes nullables (`tonalite`, `materiau`, `nombre_trous`, `niveau`), valeurs contrôlées par enum PHP. | Simple, filtrable, indexable. | Une caractéristique nouvelle = migration ; s'applique à toutes les catégories. | M |
| B. Attributs JSON par catégorie | Colonne `attributs` (JSON) validée selon un schéma par catégorie. | Souple. | Filtrage indexable seulement via colonnes générées ; validation applicative lourde. | L |
| C. Modèle générique (EAV) | Tables `characteristic` (UUIDv7) et `product_characteristic_value`, valeurs codées, libellés en traduction. | Ajout sans code ni migration, gérable en EasyAdmin. | Le plus lourd : requêtes jointes, validation, écran d'administration à concevoir. | L |

**Recommandation (à arbitrer).** Option A si l'utilisateur fixe une liste courte et stable de caractéristiques. Option C seulement s'il veut les ajouter lui-même sans intervention technique. Dans tous les cas : valeurs admises en code (enum), libellés via le traducteur, et ADR de `architecte` avant implémentation.

**Contraintes techniques.**
- Valeurs contrôlées : une valeur saisie hors liste est refusée.
- Un produit sans valeur n'apparaît pas dans un filtre qui l'exige.
- Les clés de filtre viennent d'une **liste blanche**, jamais d'un nom de colonne ou d'un chemin JSON reçu de la requête.

**Décisions métier attendues.**
1. Liste exacte des caractéristiques et valeurs admises (tonalités, matériaux, niveaux).
2. Lesquelles sont propres à une catégorie (ex. nombre de trous) et lesquelles sont communes.
3. Obligatoires ou facultatives à la saisie par l'administrateur.
4. Qui les renseigne (back-office) et comment elles s'affichent sur la fiche produit.

**Migration.** Option A : `ADD COLUMN` nullables, additives. Option C : création de deux tables. Les fixtures et `ProductFactory` devront être mises à jour.

**Sécurité.** Liste blanche des clés ; validation des valeurs au formulaire EasyAdmin (`admin-crud`).

**Effort.** M (option A) à L (options B et C).

**Dépendances Composer.** Aucune.

**Risques.**
- Décision métier non prise : blocage.
- Données incomplètes : produits exclus des filtres sans être signalés.
- Saisie hétérogène par l'administrateur, sans valeurs contrôlées.
- Plusieurs migrations successives si la liste évolue.

**Tests à prévoir.** Chaque filtre seul et combiné ; valeur hors liste rejetée (404) ; pagination conservée ; produits sans valeur exclus ; vérification des index par `EXPLAIN` ; saisie en back-office.

---

## 5. Récupération du mot de passe

**Objectif.** Lien « Mot de passe oublié » : un email contient un lien à usage unique, qui ouvre un formulaire de nouveau mot de passe.

**Bénéfice.** Aujourd'hui, un client qui perd son mot de passe est bloqué (ADR 0005 : pas de modification en back-office). Prérequis d'une boutique réelle.

**Contraintes techniques.**
- Le jeton est aléatoire (32 octets, `random_bytes`) ; seul son **empreinte SHA-256** est stockée. Le jeton en clair ne vit que dans le lien.
- Le lien est construit avec un hôte de confiance : traiter d'abord le point **B1** (`framework.trusted_hosts` ou `DEFAULT_URI`), sinon l'en-tête `Host` pourrait fournir le domaine du lien.
- Pour éviter que le jeton finisse dans les journaux ou un en-tête `Referer`, la validation GET redirige aussitôt vers une page sans jeton dans l'URL (jeton conservé en session pour la saisie).
- Envoi par la file Messenger (outbox), pas en SMTP synchrone, pour que la réponse ne révèle rien par son délai.
- Contenu du courriel : aucun mot de passe, aucune donnée personnelle superflue. Visible dans Mailpit en dev.

**Modèle de données.** Entité `PasswordResetToken`, table `password_reset_token` :

| Colonne | Type SQL | Null | Remarque |
| --- | --- | --- | --- |
| `id` | `BINARY(16)` PK | non | UUIDv7. |
| `user_id` | `BINARY(16)` FK | non | `ON DELETE CASCADE` (un jeton n'a pas de valeur sans son compte). |
| `token_hash` | `CHAR(64)` | non | SHA-256 du jeton, `UNIQUE`. |
| `expires_at` | `DATETIME` | non | Durée à décider (30 à 60 minutes recommandées). |
| `used_at` | `DATETIME` | oui | Renseigné à l'usage : usage unique. |
| `created_at` | `DATETIME` | non | Constructeur. |

Purge des jetons expirés par une commande console, à prévoir.

**Migration.** Additive : `CREATE TABLE password_reset_token`. Table `user` inchangée.

**Sécurité.**
- Réponse identique que le compte existe ou non (« Si un compte correspond à cette adresse, un lien vient d'être envoyé. »).
- Nouveau limiteur `password_reset` (par IP et par email, `sliding_window`), même principe que `inscription`.
- Une nouvelle demande invalide les jetons précédents ; un jeton utilisé ou expiré est refusé.
- Nouveau mot de passe : mêmes règles que l'inscription (à reprendre de `App\Dto\Inscription` et de `InscriptionType` ; à vérifier à l'implémentation), hachage par `UserPasswordHasherInterface`.
- Après changement, les sessions et les cookies `remember_me` existants sont invalidés **automatiquement** par `User::__serialize()` et la signature `remember_me` (vérifié dans le code).
- Le `login_throttling` existant ne couvre pas cette route : le limiteur dédié est nécessaire.

**Dépendances Composer.** Aucune obligatoire (composants `mailer`, `rate-limiter` et `password-hasher` déjà présents). Alternative : `symfonycasts/reset-password-bundle`, non installé, à évaluer (il ajoute sa propre entité et une dépendance à maintenir).

**Effort.** M.

**Risques.**
- Énumération par le délai ou par le texte de réponse.
- Jeton dans les journaux du serveur (nginx) si l'URL n'est pas redirigée.
- Courriel non remis si le worker `messenger` n'est pas lancé (file bloquée).
- Lien faux si le point B1 n'est pas traité.

**Tests à prévoir.**
- Compte inconnu et compte existant : même réponse.
- Jeton expiré, réutilisé ou inventé : refusé.
- Jeton stocké haché (la valeur en clair n'est jamais en base).
- Changement de mot de passe : ancienne session et cookie `remember_me` invalides.
- Mot de passe faible refusé.
- Limiteur atteint : réponse 429.
- Courriel mis en file (assertions Messenger ; `MAILER_DSN` vaut `null://` en test).

**Décision attendue.**
1. Durée de validité du lien (30, 60 minutes ?).
2. Limites de demandes (ex. 3 par heure et par email, 5 par heure et par IP ?).
3. Texte du courriel (validation de l'utilisateur).

---

## 6. Vérification de l'adresse e-mail

**Objectif.** À l'inscription, un lien envoyé à l'adresse confirme qu'elle appartient bien à la personne.

**Bénéfice.** Limite les comptes à fausse adresse et les abus à l'inscription. Surtout, le courriel de confirmation de commande (`Order.customerEmail`) n'arrive plus chez un tiers par erreur de saisie.

**Décision métier préalable : que peut faire un compte non vérifié ?**
- (a) Tout, sans restriction : la vérification devient purement informative.
- (b) Naviguer et remplir le panier, mais **pas de commande** tant que l'adresse n'est pas vérifiée (**recommandé**, garde sur `checkout`).
- (c) Commander, mais **pas de paiement** tant que l'adresse n'est pas vérifiée.

**Contraintes techniques.**
- Lien signé avec `UriSigner` (composant HttpKernel, signature par `APP_SECRET`, expiration intégrée) : pas de table dédiée. Une rotation de `APP_SECRET` invalide les liens en attente. Un usage unique n'est pas garanti par le lien seul : la confirmation est idempotente (un compte déjà vérifié reçoit un message neutre).
- Confirmation sur une page GET qui affiche un bouton POST : les scanners d'emails qui suivent les liens ne vérifient pas le compte à la place de l'utilisateur.
- Contrôle d'accès par **voter ou garde**, pas par un nouveau rôle, pour ne pas modifier `User::getRoles()`.
- Hôte du lien : traiter le point **B1** avant.
- Renvoi du lien : limiteur dédié, réponse neutre.
- Si un changement d'email est un jour ajouté au profil, il devra réinitialiser la vérification.

**Modèle de données.** Colonne `email_verified_at` sur `user` : `DATETIME` nullable (`emailVerifiedAt`, `DATETIME_IMMUTABLE`). `NULL` = non vérifié.

**Migration.** Additive : `ALTER TABLE user ADD email_verified_at DATETIME DEFAULT NULL`. Comptes existants : **décision** (laisser `NULL` ou marquer vérifiés, ex. `UPDATE user SET email_verified_at = created_at`). Les comptes de démo (`admin@example.com`, `client@example.com`) doivent être marqués vérifiés dans les fixtures, sinon ils seront bloqués par la règle (b).

**Sécurité.**
- Signature et expiration vérifiées à chaque ouverture du lien ; lien falsifié refusé.
- Pas de révélation de l'existence d'un compte au renvoi.
- Limiteur sur le renvoi (par email et par IP).

**Dépendances Composer.** Aucune (`UriSigner` fait partie du composant HttpKernel). Alternative `symfonycasts/verify-email-bundle` : à évaluer.

**Effort.** M (plus si la politique (b) ou (c) impose des gardes dans le tunnel de commande).

**Risques.**
- Comptes existants bloqués par une mauvaise migration.
- Courriel non reçu et aucun renvoi possible : impasse.
- Couplage avec la proposition 5 (même infrastructure de courriel et de lien) : à traiter ensemble.
- Commandes déjà passées par un compte non vérifié : sort à décider.

**Tests à prévoir.**
- Lien expiré, falsifié, ou valide ; vérification idempotente.
- Commande refusée (politique b) ou paiement refusé (politique c) pour un compte non vérifié.
- Fixtures de démo vérifiées.
- Renvoi limité.
- Courriel visible dans Mailpit en dev.

**Décision attendue.**
1. Politique (a), (b) ou (c).
2. Comptes existants : vérifiés d'office ou non ?
3. Durée de validité du lien (ex. 24 heures).

---

## Tableau comparatif

| # | Proposition | Valeur | Effort | Migration | Risque |
| --- | --- | --- | --- | --- | --- |
| 1 | Favoris | Moyenne (collectionneurs) | S | Oui, additive (`favorite`) | Faible |
| 2 | Comparateur | Moyenne sans caractéristiques, forte avec | S (M avec caractéristiques) | Non (session) | Faible |
| 3 | Guide de choix | Forte pour les débutants | S (page) à M (questionnaire) | Non | Moyen (contenu à valider) |
| 4a | Filtre de prix | Moyenne | S | Non (index optionnel) | Faible |
| 4b | Filtres caractéristiques | Forte pour les collectionneurs | M (colonnes) à L (EAV) | Oui | Élevé (décision métier et modèle) |
| 5 | Récupération du mot de passe | Élevée (client bloqué sinon) | M | Oui (`password_reset_token`) | Moyen (sécurité) |
| 6 | Vérification de l'email | Moyenne à élevée | M | Oui (`email_verified_at`) | Moyen (comptes existants, blocage) |

## Ordre de réalisation recommandé

1. **Décisions de l'utilisateur** : politique de vérification (6), liste des caractéristiques (4b), favoris réservés aux comptes (1), durées et limites (5).
2. **Prérequis B1** : `framework.trusted_hosts` ou `DEFAULT_URI` côté serveur. Sans lui, les liens des propositions 5 et 6 ne sont pas fiables.
3. **Filtre de prix (4a)** : S, sans migration, sans décision bloquante.
4. **Favoris (1)** : S, migration simple, aucune dépendance.
5. **Récupération du mot de passe (5)** : M, comble une lacune réelle ; pose l'infrastructure de jetons et de courriels.
6. **Vérification de l'email (6)** : M, réutilise l'infrastructure de la proposition 5.
7. **Guide de choix, page statique (3)** : S, dès que les textes sont fournis ; le questionnaire attend la proposition 4b.
8. **Caractéristiques (4b)** : ADR de `architecte`, puis implémentation (`dev-symfony`, `migrations`, `admin-crud`).
9. **Comparateur (2)** : version minimale à tout moment ; version utile après la proposition 4b.

Les propositions 5 et 6 ont des dépendances communes (courriels, liens, limiteurs) : les traiter dans la même branche ou à la suite l'une de l'autre.

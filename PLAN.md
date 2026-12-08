# Plan pour bien débuter

[Retour à l'accueil](README.md)

Feuille de route conseillée par Claude pour faire avancer le projet, de la stack Docker jusqu'à la préproduction.
Chaque étape indique l'agent à utiliser (voir `.claude/models.md`) et se termine par un passage de `verificateur`.

> **Méthode conseillée pour chaque étape**
> 1. Créer une branche dédiée (ex. : `feature/03-docker`) — Claude ne crée ni branche ni commit.
> 2. `/clear` avant de commencer : une étape = une conversation propre.
> 3. Pour une étape structurante, passer en mode plan (`Shift+Tab`) ou demander l'agent `architecte` avant de coder.
> 4. Terminer par `verificateur`, relire le `git diff`, puis committer soi-même.
> 5. Vérifier qu'une note a bien été ajoutée dans `documentation-dev/` et que `.claude/MEMORY.md` est à jour.

---

## Étape 0 — Décisions et préalables

Ces choix bloquent la suite du projet (modèle de données, fixtures, textes) : **à trancher avant l'étape 4**.

- [x] Choisir la **famille d'instruments** : les **pipeaux** (fait le 2026-11-30), élargie aux **flûtes** le 2026-12-02 (catégories Ocarina et Pipeau, boutique « Les Flûtes Magiques », renommée Sylphéa le 2026-12-08).
- [x] Définir le **public cible** : passionnés de musique et **collectionneurs** (fait le 2026-11-30).
- [x] Lister les **langues étrangères** de la future traduction : **anglais, allemand, néerlandais** (fait le 2026-11-30).
- [x] Reporter ces décisions dans `.claude/MEMORY.md` (section « Décisions ») et dans le `README.md` (fait le 2026-11-30).
- [x] Ajouter un `.gitattributes` (fins de ligne LF).
- [x] Mettre à jour le « Point de reprise » de `.claude/MEMORY.md` (fait le 2026-11-27, branche `feature/03-install-prerequis`).

## Étape 1 — Stack Docker de dev

**Agent :** `devops` (Sonnet)

- [x] `compose.yaml` avec les 5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit).
- [x] Dossier `docker/` : `Dockerfile` PHP (extensions `intl`, `pdo_mysql`, `gd`/`imagick` pour Liip, `opcache`, Composer), configuration Nginx.
- [x] Volumes persistants pour la base, healthcheck MariaDB.
- [x] Ports : site `8000`, phpMyAdmin `8080`, Mailpit `8025`.
- [x] Attention WSL : travailler dans le système de fichiers Linux (`/home/...`), pas dans `/mnt/c/...` (performances et droits).
- [x] Vérification : `docker compose up -d --build` puis `docker compose ps` (tous les services `healthy` / `running`) (fait le 2026-11-30 : 5 services Up, base et Mailpit healthy).

## Étape 2 — Squelette Symfony 7.4 LTS

**Agent :** `dev-symfony` (Sonnet)

- [x] Générer le squelette `--webapp` **dans le conteneur `php`** (fait le 2026-11-30 : Symfony 7.4.25).
- [x] Configurer `.env` / `.env.local` : `DATABASE_URL` (MariaDB 11.4), `MAILER_DSN` (Mailpit).
- [x] Vérifier que `http://localhost:8000` affiche la page d'accueil Symfony (« Welcome to Symfony! », 404 normal sans route).
- [x] Ne jamais committer `.env.local` ni de secrets (`.env.local` ignoré par git).

## Étape 3 — Installation des bundles

**Agent :** `dev-symfony` (Sonnet)

- [x] `vich/uploader-bundle`, `liip/imagine-bundle` (fait le 2026-12-02 : 3.0.0 et 2.19.0, config minimale écrite à la main)
- [x] `easycorp/easyadmin-bundle` (v5) (5.10.4)
- [x] `symfony/ux-twig-component`, `symfony/ux-live-component`, `symfony/ux-turbo` (3.8.x)
- [x] `symfony/workflow` (7.4.24 ; `order_process` reste à configurer)
- [x] En `--dev` : `doctrine/doctrine-fixtures-bundle`, `zenstruck/foundry` (4.3.1 et 2.17.1)
- [x] Lints : `lint:container`, `lint:twig`, `lint:yaml` (via `verificateur`) (OK le 2026-12-02).

## Étape 4 — Modèle de données

**Agents :** `architecte` (Opus) → `dev-symfony` → `migrations` → `verificateur`

- [x] Faire concevoir le schéma par `architecte` (et le documenter dans `docs/architecture/database-schema.md`) (fait le 2026-12-02 : ADR 0001 et 0002).
- [x] Entités prévues : `User`, `Product`, `Category` (catégorie extensible), `Order` (table `customer_order`), `OrderItem` (fait le 2026-12-02).
- [x] Règles à respecter (CLAUDE.md §4.1) :
  - UUIDv7 pour `Product`, `Order`, `User` ;
  - montants en **centimes (`int`)**, jamais de `float` ;
  - `imageFilename` en `VARCHAR(255)`, jamais de BLOB ;
  - `OrderItem` = snapshot immuable (`productName`, `productImage`, `unitPriceInCents`).
- [x] Enum `App\Enum\OrderStatus` (BackedEnum), workflow `order_process` configuré sur l'enum.
- [x] Migrations uniquement (`make:migration` + `doctrine:migrations:migrate`), jamais de `schema:update --force` (`Version20261202091239`, appliquée en dev et en test).

## Étape 5 — Données de démo

**Agent :** `testeur` (Sonnet) — propriétaire des factories / stories Foundry

- [x] Factories Foundry pour chaque entité, avec des données réalistes de flûtes (famille choisie à l'étape 0) (fait le 2026-12-02 : catégorie Ocarina, 12 produits ; catégorie Pipeau et 6 produits ajoutés à l'étape intermédiaire « famille flûtes »).
- [x] Story de démo + `doctrine:fixtures:load -n` (comptes `admin@example.com` / `admin` et `client@example.com` / `client`, 6 commandes via le workflow).
- [x] Quelques images de démo dans `public/uploads/products/` (générées par GD au chargement, non versionnées).

## Étape 6 — Catalogue (front public)

**Agent :** `dev-symfony` (Sonnet)

- [x] Layout Twig de base (AssetMapper, zéro Node.js) (fait le 2026-12-02 : CSS maison).
- [x] Liste des produits, page détail (URL avec UUID), miniatures LiipImagine (pagination, filtre par catégorie, filtres `product_thumb` et `product_large`).
- [x] Contrôleurs maigres : la logique va dans des services / repositories (`ProductRepository`, extension Twig `|prix`).

## Étape 7 — Authentification

**Agents :** `dev-symfony` → `auditeur-securite` (Opus)

- [x] Inscription, connexion, déconnexion, rôles `ROLE_USER` / `ROLE_ADMIN` (fait le 2026-12-02).
- [x] Protection CSRF, hachage des mots de passe, contrôle d'accès (audit `auditeur-securite` : 0 critique/élevé ; limiteur d'inscription, temps de connexion constant, `symfony/lock`, remember_me durci, en-têtes nginx).

## Étape 8 — Panier (Symfony UX Live)

**Agents :** `architecte` (si besoin) → `dev-symfony` → `testeur`

- [x] `App\Service\CartService` (session, paires `[productUuid => quantity]`) (fait le 2026-12-02).
- [x] `AddToCartButtonComponent` et `CartLiveComponent` (`#[AsLiveComponent]`), **aucun `fetch()` manuel** (+ `CartCounterComponent` dans l'en-tête, page `/panier`).
- [x] Tests unitaires du `CartService` (et tests des composants Live et de `/panier`).

## Étape 9 — Commande et workflow `order_process`

**Agents :** `architecte` (Opus) → `dev-symfony` → `testeur`

- [x] `state_machine` `order_process` : `cart` → `pending_payment` → `paid` → `shipped` (+ `cancelled`, `refunded`).
- [x] Création de la commande depuis le panier, avec snapshot des `OrderItem`, dans une transaction.
- [x] Interdiction de `$order->setStatus(...)` direct : uniquement des transitions.
- [x] Vérifier avec `workflow:dump order_process`.

## Étape 10 — Paiement factice

**Agents :** `dev-symfony` → `testeur` → `auditeur-securite`

- [x] `PaymentGatewayInterface` + implémentation factice.
- [x] `FakePaymentController` avec 3 boutons : Succès (`pay`), Échec (flash + retour checkout), Abandon (`cancelled`).
- [x] `EventSubscriber` sur `workflow.order_process.completed.pay` : décrémentation du stock + email de confirmation (visible dans Mailpit).
- [x] Tests fonctionnels des 3 scénarios.

## Étape 11 — Back-office EasyAdmin

**Agent :** `admin-crud` (Haiku), `dev-symfony` si logique métier

- [x] Dashboard + CRUD `Product` (upload d'image via Vich), `User`, `Order` (lecture seule + transitions de workflow).
- [x] Accès réservé à `ROLE_ADMIN`.

## Étape 12 — Qualité, sécurité et documentation

**Agents :** `testeur`, `auditeur-securite`, `redacteur-docs`

- [x] Couverture de tests sur les parties critiques (panier, commande, paiement, stock).
- [x] Audit de sécurité complet (uploads, CSRF, contrôle d'accès, secrets).
- [x] Rédiger `docs/architecture/overview.md`, `docs/devops/docker-setup.md`, ADR dans `docs/architecture/decisions/`.
- [x] Optionnel : ajouter PHPStan et PHP-CS-Fixer (PHPStan seul, niveau 6 ; PHP-CS-Fixer écarté, noté dans `MEMORY.md`).

## Étape 13 — CI et préproduction

**Agents :** `auditeur-securite` → `devops` → `verificateur`

- [x] GitHub Actions : installation, lints, migrations sur une base de test, PHPUnit à chaque push / pull request (`.github/workflows/ci.yml`, première exécution à constater sur GitHub).
- [ ] Déploiement sur VPS de préproduction (`docs/devops/vps-preprod.md`).

## Plus tard

- [ ] Traduction (Symfony Translation) dans les langues choisies à l'étape 0.
- [ ] Passerelle Stripe en mode test (composant `Webhook`), derrière `PaymentGatewayInterface`.
- [ ] Expédition simulée (transition `shipped`) et remboursements (`refunded`).
- [ ] Production.

---

## Conseils d'utilisation de Claude Code

- **Une étape = une branche = une conversation.** `/clear` entre deux tâches pour économiser le contexte.
- **Planifier avant de coder** pour les étapes 4, 8, 9 et 10 : mode plan ou agent `architecte`.
- **Toujours relire le `git diff`** avant de committer : Claude ne committe jamais.
- **Toutes les commandes passent par le conteneur** : `docker compose exec php ...`.
- **Ne pas inventer** ce qui n'est pas décidé (famille d'instruments, public cible) : le noter dans `MEMORY.md` dès que c'est tranché.
- **`/code-review`** avant chaque pull request, **`/context`** si une session devient lente.

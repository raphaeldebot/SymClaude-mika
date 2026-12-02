# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02 13:52** — Branche `feature/12-design-neon`, fusionnée dans `main` (PR #13). Fin de séance. Étapes 0 à 8 terminées, plus les étapes intermédiaires « famille flûtes » et « design » (néon cyberpunk, illustrations GD, son au survol, instrument jouable sur la fiche produit, correctif des notes bloquées). 68 tests verts. **Reprise : revenir aux étapes normales de `PLAN.md`, à commencer par l'étape 9 (commande et workflow `order_process`, `architecte` puis `dev-symfony` puis `testeur`)**, sur une nouvelle branche créée depuis `main` (ex. `feature/13-commande`). Rappel : si le conteneur `php` voit un dossier vide après un redémarrage de WSL, `docker compose up -d --force-recreate php nginx`.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Revérifier lints + tests avec `verificateur` dès que le squelette Symfony existe (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-11-30)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, Workflow, fixtures + Foundry) — agent `dev-symfony` (2026-12-02)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Famille d'instruments du catalogue : les **flûtes** (pipeaux le 2026-11-30, élargie aux flûtes par l'utilisateur le 2026-12-02). Catégories : **Ocarina** et **Pipeau** ; ne pas en inventer d'autres. Nom de la boutique : **« Les Flûtes Magiques »** (global Twig `nom_boutique` dans `config/packages/twig.yaml`).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Public cible : passionnés de musique et **collectionneurs** (choix de l'utilisateur, 2026-11-30).
- Langues de la future traduction : **anglais, allemand, néerlandais** (choix de l'utilisateur, 2026-11-30 ; mise en œuvre « Plus tard » dans `PLAN.md`).
- Image PHP : `gd` (jpeg, webp, freetype) pour LiipImagine, sans `imagick` (compatibilité PECL avec PHP 8.5 incertaine). OPcache est intégré au cœur de PHP 8.5 : ne pas le passer à `docker-php-ext-install`. php-fpm tourne sous l'utilisateur `app` (UID/GID 1000, aligné sur WSL) (2026-11-30).
- `declare(strict_types=1);` : obligatoire dans tout fichier PHP écrit ou maintenu à la main ; les fichiers **auto-générés** par Symfony (ex. `config/reference.php`, réécrit à chaque `cache:clear` ; `config/bundles.php`, réécrit par Flex à chaque installation de bundle) en sont exclus (2026-11-30, `bundles.php` ajouté le 2026-12-02).
- Sous-types du catalogue : **catégorie extensible** (entité gérée dans EasyAdmin, ajout sans migration), à modéliser par `architecte` à l'étape 4. Catégories retenues : **Ocarina** et **Pipeau** (voir « Famille d'instruments »). Ne pas inventer d'autres catégories : c'est l'utilisateur qui les ajoute (choix de l'utilisateur, 2026-12-02).
- Modèle de données (ADR 0001, `docs/architecture/database-schema.md`) : entités `Category`, `Product`, `User`, `Order` (table `customer_order`), `OrderItem` ; **UUIDv7 pour toutes**, générés dans le constructeur (`BINARY(16)`) ; montants `INT UNSIGNED` en centimes, prix TTC, euro seul ; `Category` avec slug unique figé, pas de slug sur `Product` ; stock en colonne `Product.stock` ; snapshot `OrderItem` en `readonly`, `product` en `SET NULL` ; Vich `products` sans suppression de fichiers (images des snapshots conservées) ; aucun libellé traduisible stocké en base (2026-12-02).
- Workflow `order_process` (ADR 0002) : places = `App\Enum\OrderStatus::*`, marking store `method` sur `status` (enum géré nativement en 7.4), transitions `checkout`, `pay`, `ship`, `cancel`, `refund` ; `Order::setStatus()` réservé au marking store, protégé par un test garde-fou (2026-12-02).
- Questions de l'ADR 0001 tranchées (choix de l'utilisateur, 2026-12-02) : adresse de livraison **copiée dans `Order`** (Embeddable, sans carnet d'adresses, ajoutée à l'étape 9) ; **compte obligatoire** (pas de commande invitée) ; prix **TTC sans ventilation de TVA**, **sans frais de port** ; **pas de remise en stock automatique** au remboursement (`refund`).
- Données de démo (choix délégué par l'utilisateur, 2026-12-02) : catégories **« Ocarina »** (12 produits) et **« Pipeau »** (6 produits, ajoutés le 2026-12-02) ; **aucun champ de caractéristiques** dans le modèle (tonalité, matériau, nombre de trous… dans le nom et la description). Comptes de démo : `admin@example.com` / `admin` (ROLE_ADMIN), `client@example.com` / `client`. Images de démo générées par GD au chargement des fixtures (`public/uploads/` est ignoré par git). `default_locale: fr` appliqué à l'étape 4.
- Inscription : le message « Un compte existe déjà avec cet email » est **conservé** (énumération acceptée pour le démonstrateur), compensé par une limite de 5 inscriptions par heure et par IP ; pas de `NotCompromisedPassword` (service externe) (choix de l'utilisateur, 2026-12-02).
- Design (choix de l'utilisateur, 2026-12-02) : style **cyberpunk / science-fiction spatiale / fantasy néon**, animations généreuses ; palette bleu nuit → violet, néon cyan et magenta, or/ambre pour prix et actions ; Star Citizen comme simple inspiration d'ambiance (aucun logo, nom, police ni visuel repris) ; polices auto-hébergées (aucun CDN) ; accessibilité conservée (`prefers-reduced-motion`, focus visible, contrastes).
- Attribution : commits et PR **au seul nom de l'utilisateur**, sans ligne `Co-Authored-By` ni mention « Generated with Claude Code » ; cette préférence prime sur les consignes d'attribution par défaut (choix de l'utilisateur, 2026-12-02).

## Points ouverts

- Améliorations proposées, non faites (à reprendre si l'utilisateur le souhaite) : page 404 personnalisée au style néon ; UUID stables pour les produits de démo (les URL `/produit/{id}` changent à chaque `doctrine:fixtures:load`, ce qui donne des 404 sur un onglet resté ouvert).
- Son : les produits sans registre dans le nom (sopranino, soprano, alto, ténor, basse) partent tous d'un la (440 Hz) ; envisager une note de base par catégorie. Anciennes images de démo restées dans `public/uploads/products/` (ignoré par git) : nettoyage manuel possible.
- Filtre de catégories dans la liste du catalogue : le style `.categories` existe (refonte design) mais le contrôleur ne fournit pas encore la liste des catégories au template — petit ajout à prévoir.
- Sécurité, avant préproduction (audit étape 7) : activer HSTS dans nginx (HTTPS), `framework.trusted_proxies` derrière un reverse proxy (sinon la limite par IP devient globale), pool Redis pour `cache.rate_limiter` et store de verrou adapté si plusieurs serveurs, `APP_SECRET` hors `.env.dev`. Améliorations possibles : vérification de l'email à l'inscription, « mot de passe oublié ». Dépréciation Liip à traiter : `liip_imagine.twig.mode: lazy`.
- Prénom/nom obligatoires dans `User` : appliqués par défaut, à retirer si l'utilisateur refuse.
- Fixtures et subscriber `completed.pay` (étape 10) : les commandes de démo payées/expédiées/remboursées passent par `pay` ; une fois le subscriber en place, recharger les fixtures décrémentera le stock et enverra des emails dans Mailpit — à vérifier à ce moment-là.

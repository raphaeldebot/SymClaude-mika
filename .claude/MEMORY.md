# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02 10:29** — Branche `feature/08-catalogue`. Étape 6 terminée : catalogue public — `/` (redirection), `/catalogue` (9 produits par page, `#[MapQueryString] CatalogueQuery`), `/catalogue/categorie/{slug}`, `/produit/{id}` (UUID, 404 si inactif) ; filtre Twig `|prix` (centimes → « 1 499,00 € », sans float) ; filtres Liip `product_thumb` et `product_large` ; layout et CSS maison (blocs vides `nav_panier`, `nav_compte`, `ajout_panier` réservés aux étapes 7-8). 35 tests verts. Prochaine étape : étape 7 (authentification, `dev-symfony` puis `auditeur-securite`). Rappel : si le conteneur `php` voit un dossier vide après un redémarrage de WSL, `docker compose up -d --force-recreate php nginx`.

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
- Famille d'instruments du catalogue : les **pipeaux** (choix de l'utilisateur, 2026-11-30). Les sous-types / catégories de pipeaux restent à décider (étape 4 de `PLAN.md`) — ne pas les inventer.
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Public cible : passionnés de musique et **collectionneurs** (choix de l'utilisateur, 2026-11-30).
- Langues de la future traduction : **anglais, allemand, néerlandais** (choix de l'utilisateur, 2026-11-30 ; mise en œuvre « Plus tard » dans `PLAN.md`).
- Image PHP : `gd` (jpeg, webp, freetype) pour LiipImagine, sans `imagick` (compatibilité PECL avec PHP 8.5 incertaine). OPcache est intégré au cœur de PHP 8.5 : ne pas le passer à `docker-php-ext-install`. php-fpm tourne sous l'utilisateur `app` (UID/GID 1000, aligné sur WSL) (2026-11-30).
- `declare(strict_types=1);` : obligatoire dans tout fichier PHP écrit ou maintenu à la main ; les fichiers **auto-générés** par Symfony (ex. `config/reference.php`, réécrit à chaque `cache:clear` ; `config/bundles.php`, réécrit par Flex à chaque installation de bundle) en sont exclus (2026-11-30, `bundles.php` ajouté le 2026-12-02).
- Sous-types du catalogue : **catégorie extensible** (entité gérée dans EasyAdmin, ajout sans migration), à modéliser par `architecte` à l'étape 4. Seul sous-type retenu pour l'instant : l'**ocarina** — l'utilisateur accepte une famille plus large que les pipeaux au sens strict (l'ocarina est une flûte globulaire). Ne pas inventer d'autres catégories : c'est l'utilisateur qui les ajoute (choix de l'utilisateur, 2026-12-02).
- Modèle de données (ADR 0001, `docs/architecture/database-schema.md`) : entités `Category`, `Product`, `User`, `Order` (table `customer_order`), `OrderItem` ; **UUIDv7 pour toutes**, générés dans le constructeur (`BINARY(16)`) ; montants `INT UNSIGNED` en centimes, prix TTC, euro seul ; `Category` avec slug unique figé, pas de slug sur `Product` ; stock en colonne `Product.stock` ; snapshot `OrderItem` en `readonly`, `product` en `SET NULL` ; Vich `products` sans suppression de fichiers (images des snapshots conservées) ; aucun libellé traduisible stocké en base (2026-12-02).
- Workflow `order_process` (ADR 0002) : places = `App\Enum\OrderStatus::*`, marking store `method` sur `status` (enum géré nativement en 7.4), transitions `checkout`, `pay`, `ship`, `cancel`, `refund` ; `Order::setStatus()` réservé au marking store, protégé par un test garde-fou (2026-12-02).
- Questions de l'ADR 0001 tranchées (choix de l'utilisateur, 2026-12-02) : adresse de livraison **copiée dans `Order`** (Embeddable, sans carnet d'adresses, ajoutée à l'étape 9) ; **compte obligatoire** (pas de commande invitée) ; prix **TTC sans ventilation de TVA**, **sans frais de port** ; **pas de remise en stock automatique** au remboursement (`refund`).
- Données de démo (choix délégué par l'utilisateur, 2026-12-02) : **une seule catégorie, « Ocarina »** (les autres s'ajouteront dans l'admin) ; **aucun champ de caractéristiques** dans le modèle (tonalité, matériau, nombre de trous… dans le nom et la description). Comptes de démo : `admin@example.com` / `admin` (ROLE_ADMIN), `client@example.com` / `client`. Images de démo générées par GD au chargement des fixtures (`public/uploads/` est ignoré par git). `default_locale: fr` appliqué à l'étape 4.
- Attribution : commits et PR **au seul nom de l'utilisateur**, sans ligne `Co-Authored-By` ni mention « Generated with Claude Code » ; cette préférence prime sur les consignes d'attribution par défaut (choix de l'utilisateur, 2026-12-02).

## Points ouverts

- Libellé de la famille d'instruments : « pipeaux » n'est plus exact au sens strict depuis l'ajout de l'ocarina — décider s'il faut le reformuler (README.md, CLAUDE.md, PLAN.md) ou le garder comme nom d'usage.
- Prénom/nom obligatoires dans `User` : appliqués par défaut, à retirer si l'utilisateur refuse.
- Nom de la boutique : « La Boutique des Pipeaux » provisoire (`templates/base.html.twig`), lié au libellé de la famille — à confirmer par l'utilisateur.
- `CategoryFactory` crée « Ocarina » par défaut à chaque appel : dans les tests, plusieurs produits doivent partager une catégorie (`'category' => CategoryFactory::createOne()`), sinon violation d'unicité. Envisager un nom par défaut aléatoire (le garder « Ocarina » seulement dans `AppStory`).
- Fixtures et subscriber `completed.pay` (étape 10) : les commandes de démo payées/expédiées/remboursées passent par `pay` ; une fois le subscriber en place, recharger les fixtures décrémentera le stock et enverra des emails dans Mailpit — à vérifier à ce moment-là.

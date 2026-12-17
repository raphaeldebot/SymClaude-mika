# Sylphéa — L'art du souffle

Boutique en ligne de flûtes (ocarinas et pipeaux) : démonstrateur e-commerce construit avec **Symfony 7.4 LTS**, réalisé dans le cadre du TP Webdev 2026 « Symfony With Claude ».

> **Projet de démonstration : aucun paiement réel, aucune expédition réelle.** Le paiement est simulé par une banque factice, et les e-mails sont capturés par Mailpit.

La boutique s'appelait « Les Flûtes Magiques » avant le 2026-12-08. Accroche : « Chaque souffle raconte une histoire ». Public cible : passionnés de musique et collectionneurs.

Le projet se fait en français. Une traduction en anglais, en allemand et en néerlandais est prévue (non mise en œuvre).

## Fonctionnalités

- **Accueil** (`/`) : une carte par collection (Ocarina, Pipeau) et les dernières nouveautés.
- **Recherche prédictive** dans l'en-tête : suggestions de produits et de collections dès 2 caractères (composant Live `RechercheEntete`).
- **Catalogue** (`/catalogue`, `/catalogue/categorie/{slug}`) : recherche, tri, « en stock seulement » et fourchette de prix en euros, appliqués sans bouton (composant Live `CatalogueProduits`). L'URL reflète les filtres, donc un lien partagé ou un rechargement donne le même résultat. 9 produits par page.
- **Fiche produit** (`/produit/{id}`) : image, prix, disponibilité, suggestions et instrument jouable (son coupé par défaut).
- **Compte client** : inscription, connexion, panier, tunnel de commande (livraison en Belgique), historique des commandes.
- **Paiement factice** : trois issues au choix (succès, échec, abandon). Le succès décrémente le stock et envoie un e-mail de confirmation, traité par le service `worker`.
- **Back-office** (`/admin`, réservé à `ROLE_ADMIN`) : tableau de bord (ventes simulées, ruptures, stock faible, graphiques), produits (image, ajustement du stock, activation), catégories, commandes (expédition, annulation, remboursement, paiement manuel) et utilisateurs.
- **Pages d'erreur** 403, 404, 429 et 500 au style de la boutique.

Direction artistique : [ADR 0006](docs/architecture/decisions/0006-identite-visuelle-sylphea.md) (identité) et [ADR 0007](docs/architecture/decisions/0007-refonte-ux-recherche-catalogue-live-back-office.md) (recherche, catalogue et back-office).

## Stack

- **Application** : PHP 8.5, Symfony 7.4 LTS, Doctrine ORM 3 (migrations uniquement), MariaDB 11.4.
- **Front-end** : Twig, AssetMapper (zéro Node.js), Symfony UX (Twig Components, Live Components, Turbo), Stimulus. Polices Cormorant Garamond et Inter auto-hébergées (aucun CDN).
- **Médias** : VichUploaderBundle (upload), LiipImagineBundle (miniatures GD). Les fichiers sont dans `public/uploads/products/`, jamais en base.
- **Back-office** : EasyAdmin 5.
- **Workflow** : `symfony/workflow` (`order_process`), messagerie Messenger en outbox Doctrine.
- **Docker (développement)** : six services `nginx`, `php` (8.5-fpm), `worker`, `database` (MariaDB 11.4), `phpmyadmin` et `mailer` (Mailpit).
- **Données de démonstration** : DoctrineFixturesBundle et Foundry.

Environnements : développement (Docker local), puis préproduction (GitHub Actions, voir [github-actions.md](docs/devops/github-actions.md)). La production n'est pas prévue à ce jour.

## Démarrage rapide (développement)

Prérequis : Docker (sous Windows, dans WSL). Depuis la racine du dépôt :

```bash
docker compose build php worker
docker compose up -d
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n
```

Si le port 3306 de l'hôte est déjà utilisé : `DB_PORT=3307 docker compose up -d`.

Adresses :

- boutique : `http://localhost:8000` ; back-office : `http://localhost:8000/admin` ;
- phpMyAdmin : `http://localhost:8080` ; Mailpit (e-mails de confirmation) : `http://localhost:8025`.

Comptes de démonstration (créés par `doctrine:fixtures:load`) :

| Rôle | E-mail | Mot de passe |
| --- | --- | --- |
| Administrateur (`ROLE_ADMIN`) | `admin@example.com` | `admin` |
| Client | `client@example.com` | `client` |

Ces mots de passe ne servent qu'en développement.

## Commandes utiles

Toutes les commandes s'exécutent dans le conteneur `php` :

```bash
# Données de démonstration (vide puis recharge les tables)
docker compose exec php php bin/console doctrine:fixtures:load -n

# Migrations (jamais doctrine:schema:update --force)
docker compose exec php php bin/console doctrine:migrations:migrate -n

# Illustrations de démo : simulation par défaut, --force pour appliquer
docker compose exec php php bin/console app:illustrations:regenerer

# Contrôles
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php composer phpstan
docker compose exec php php bin/console workflow:dump order_process

# Cache
docker compose exec php php bin/console cache:clear
```

## Tests

```bash
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit --filter nomDeLaMethode
```

La suite complète dure plusieurs minutes. Elle utilise une base de test dédiée : **un seul lancement à la fois**, et pas de sortie redirigée vers `head` (voir [docker-setup.md](docs/devops/docker-setup.md#7-base-de-test-et-phpunit)).

Les contrôles manuels dans le navigateur (largeurs d'écran, clavier, lecteur d'écran, mouvement réduit) sont listés dans [liste-verification-navigateur.md](docs/devops/liste-verification-navigateur.md).

## Documentation

- Architecture : [overview.md](docs/architecture/overview.md) et [schéma de la base](docs/architecture/database-schema.md).
- Décisions d'architecture : [docs/architecture/decisions/](docs/architecture/decisions/) (ADR 0001 à 0007).
- Plan de la refonte UX : [plan-refonte-ux-2026-12.md](docs/architecture/plan-refonte-ux-2026-12.md) ; évolutions proposées : [propositions-evolution.md](docs/architecture/propositions-evolution.md).
- Environnement Docker : [docker-setup.md](docs/devops/docker-setup.md), [performance-dev.md](docs/devops/performance-dev.md), [performance-sylphea.md](docs/devops/performance-sylphea.md).
- Intégration continue : [github-actions.md](docs/devops/github-actions.md).
- Plan de réalisation du TP : [PLAN.md](PLAN.md).

## Contexte du TP

- [Cahier des charges](Cahier%20des%20charges%20%E2%80%94%20TP-WEB2026%20Symfony%20With%20Claude.md)
- [Prérequis à installer](PREREQUIS.md)
- [Liste des commandes Claude](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md) (complètes) et [résumé](RESUME.md)

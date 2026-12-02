# Étape 3 — Installation des bundles

- **Date** : 2026-12-02 09:22
- **Branche** : feature/04-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, arbitrage `config/bundles.php`, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | Installation des bundles dans le conteneur `php`, configuration minimale de Vich et Liip — terminé |
| verificateur | haiku | Lints, PHPUnit, compilation du conteneur de test — OK |

**Échecs et reprises** :
- Le montage du dépôt dans le conteneur `php` était vide (bind mount périmé après un redémarrage de WSL) : corrigé par `docker compose up -d --force-recreate php nginx`.
- `dev-symfony` s'est arrêté une première fois sans livrer son compte rendu (`SubagentHandback` refusé hors mode auto) : relancé par la session principale, rapport livré en texte.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié (auto-généré)
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `config/packages/twig_component.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-02_09-22_Etape-3-installation-bundles.md` — créé

## Résumé des changements

- Paquets installés (tous compatibles PHP 8.5 / Symfony 7.4) :
  - `vich/uploader-bundle` 3.0.0, `liip/imagine-bundle` 2.19.0 (`imagine/imagine` 1.5.4) ;
  - `easycorp/easyadmin-bundle` 5.10.4 ;
  - `symfony/ux-twig-component` 3.8.0, `symfony/ux-live-component` 3.8.1, `symfony/ux-turbo` 3.8.0 (déjà présent) ;
  - `symfony/workflow` 7.4.24 ;
  - en `--dev` : `doctrine/doctrine-fixtures-bundle` 4.3.1, `zenstruck/foundry` 2.17.1 (`fakerphp/faker` 1.24.1).
- Recipes Vich et Liip non appliquées par Flex : bundles enregistrés et configuration écrite à la main — mapping Vich `products` (`public/uploads/products`, `uri_prefix` `/uploads/products`), driver Liip `gd` et filtre `product_thumb` 300x300, route Liip. Configuration minimale, à ajuster à l'étape 4.
- `config/packages/workflow.yaml` créé vide (`framework.workflows: null`) : le workflow `order_process` reste à définir.
- `declare(strict_types=1);` rétabli dans `importmap.php` (retiré par la recipe UX) et ajouté aux fichiers PHP créés par les recipes.
- `config/bundles.php` laissé sans `declare(strict_types=1);` : Flex le réécrit à chaque installation de bundle, il est traité comme auto-généré.
- Recipe `symfony/security-csrf` ignorée (conflit de versions), sans conséquence.

## Raison

Étape 3 de `PLAN.md` : mettre en place toutes les briques de la stack avant la conception du modèle de données (étape 4).

## Vérification

Verdict de `verificateur` : **OK** — `lint:container`, `lint:twig templates/`, `lint:yaml config/` (32 fichiers), `phpunit` (aucun test à ce stade) et `debug:container --env=test` terminent en code 0. `cache:clear` OK ; `localhost:8000` répond (404 normal sans route).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (bundles cochés), « Décisions » (`config/bundles.php` ajouté aux fichiers auto-générés exclus de `strict_types`).

## Message de commit proposé

```
feat: installation des bundles (Vich, Liip, EasyAdmin 5, Symfony UX, Workflow, Foundry, fixtures)
```

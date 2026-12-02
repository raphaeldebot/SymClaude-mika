# Étape 5 — Données de démo (Foundry)

- **Date** : 2026-12-02 10:22
- **Branche** : feature/07-donnees-demo

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Choix délégué par l'utilisateur (catégorie Ocarina seule, pas de champ de caractéristiques), orchestration, rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| testeur | sonnet | Factories, story de démo, générateur d'images, test d'intégration — terminé |
| verificateur | haiku | Lints, fixtures, PHPUnit, compilation du conteneur prod, contrôles statiques — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/UserFactory.php` — créé
- `src/Factory/OrderFactory.php` — créé
- `src/Factory/ImagePlaceholderGenerator.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `tests/Story/AppStoryTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_10-22_Etape-5-donnees-de-demo.md` — créé

## Résumé des changements

- Une factory par entité ; mots de passe hashés via `UserPasswordHasherInterface` ; lignes de commande créées par `Order::addItem()` ; statuts atteints uniquement par le workflow `order_process`.
- `AppStory` : catégorie unique « Ocarina », 12 produits (prix de 1 900 à 34 900 centimes, deux en rupture, un inactif), comptes `admin@example.com` / `admin` (ROLE_ADMIN) et `client@example.com` / `client`, 6 commandes du client couvrant les 6 statuts.
- Images PNG 600x600 générées par GD au chargement des fixtures dans `public/uploads/products/` (dossier ignoré par git, aucun binaire versionné).
- Aucune entité ni migration modifiée.

## Raison

Étape 5 de `PLAN.md` : disposer de données de démo réalistes pour le front, l'admin et les tests. Choix des catégories et des caractéristiques délégué par l'utilisateur à la session principale.

## Vérification

Verdict de `verificateur` : **OK** — `lint:container` (dev et prod : le conteneur prod compile sans Foundry, deux dépréciations Liip de niveau INFO), `lint:yaml`, `doctrine:fixtures:load -n` (1 catégorie, 12 produits, 2 utilisateurs, 6 commandes, 8 lignes), `bin/phpunit` : 21 tests, 77 assertions ; `strict_types` partout, aucun float, aucun `->setStatus(` hors `Order`, une seule catégorie créée.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (données de démo), « Points ouverts » (catégories et caractéristiques retirées, point sur les fixtures et le subscriber `completed.pay` ajouté).

## Message de commit proposé

```
feat: données de démo Foundry (catégorie Ocarina, produits, comptes, commandes) avec test d'intégration
```

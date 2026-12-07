# Étape 11 — Back-office EasyAdmin, tests et durcissement

- **Date** : 2026-12-07 21:42
- **Branche** : feature/15-backoffice

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | sonnet (Sonnet 5.5) | orchestration, choix par défaut des 4 points produit ouverts, mise à jour de `PLAN.md` et de la mémoire, redémarrage du worker, rédaction de la fiche |
| architecte | opus (Opus 5.5) | ADR 0005 : socle (accès, CSRF, déconnexion), stock par ajustement relatif, transitions par pages de confirmation, paiement manuel, répartition des agents |
| admin-crud | haiku (Haiku 5.5) | Dashboard, 4 CRUD, entrée AssetMapper `admin`, enum `OriginePaiement`, badges, lien « Administration » |
| dev-symfony | sonnet (Sonnet 5.5) | suppressions protégées, `StockService`, `CommandeAdminService`, pages de confirmation, paiement manuel, compteurs en repositories, suppression du reliquat de test |
| testeur | sonnet (Sonnet 5.5) | tests de régression du stock, paiement manuel, transitions refusées, accès, badges, garde-fous d'architecture ; aucun bug trouvé dans `src/` |
| auditeur-securite | opus (Opus 5.5) | audit : 0 critique, 0 haute, 3 moyennes (flash non échappé, accès par remember-me, absence de journal d'audit), 8 basses |
| dev-symfony | sonnet (Sonnet 5.5) | correctifs M1, M2, M3, B1, B2, B4, B5, B6, B7 |
| verificateur | haiku (Haiku 5.5) | lints, schéma, suite complète : OK, 255 tests, 749 assertions (25 min 54 s) |

**Échecs et reprises** : erreurs `rmdir … Directory not empty` sur `var/cache/{dev,test}`, réglées par `rm -rf` dans le conteneur ; `static fn` utilisant `$this` dans `CategoryCrudController` (500 en liste), corrigé ; un test d'architecture a échoué puis a été corrigé. Le worker affichait un avertissement de cache après la purge : redémarré (`docker compose restart worker`).

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0005-back-office-easyadmin.md` — créé
- `src/Controller/Admin/DashboardController.php` — créé
- `src/Controller/Admin/CategoryCrudController.php` — créé
- `src/Controller/Admin/ProductCrudController.php` — créé
- `src/Controller/Admin/UserCrudController.php` — créé
- `src/Controller/Admin/OrderCrudController.php` — créé
- `src/Enum/OriginePaiement.php` — créé
- `src/Twig/OriginePaiementExtension.php` — créé
- `src/Service/Admin/StockService.php` — créé
- `src/Service/Admin/CommandeAdminService.php` — créé
- `src/Form/Admin/ConfirmationType.php` — créé
- `src/Form/Admin/AjustementStockType.php` — créé
- `src/Form/Admin/Model/AjustementStock.php` — créé
- `src/Exception/TransitionImpossibleException.php` — créé
- `src/EventListener/AdminIdentifiantInvalideListener.php` — créé
- `src/EventListener/CategorySlugListener.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/Category.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Repository/OrderItemRepository.php` — modifié
- `src/Repository/CategoryRepository.php` — modifié
- `templates/admin/dashboard.html.twig` — créé
- `templates/admin/champ/*.html.twig` (miniature, adresse, lignes_commande, origine_paiement, client) — créés
- `templates/admin/produit/ajuster_stock.html.twig` — créé
- `templates/admin/commande/confirmation.html.twig` — créé
- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — créé
- `templates/base.html.twig` — modifié
- `assets/admin.js` — créé
- `importmap.php` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/monolog.yaml` — modifié
- `config/packages/vich_uploader.yaml` — modifié
- `config/routes/test_admin.yaml` — supprimé
- `tests/Support/AdminFactice.php` — supprimé
- `tests/Controller/SecuriteControllerTest.php` — modifié
- `tests/Controller/Admin/*` (AccesAdminTest, ProduitAdminControllerTest, CatalogueAdminControllerTest, CommandeAdminControllerTest, CommandePaiementManuelAdminTest, CommandeTransitionsRefuseesAdminTest, UtilisateurAdminControllerTest, DurcissementAdminTest) — créés
- `tests/Service/Admin/CommandeAdminServiceTest.php` — créé
- `tests/Service/Admin/StockServiceTest.php` — créé
- `tests/Architecture/AdminGardeFousTest.php` — créé
- `PLAN.md` — modifié (étape 11 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Back-office `/admin` réservé à `ROLE_ADMIN` **et** à une connexion complète (pas de simple « se souvenir de moi »).
- CRUD produits (prix en centimes, image Vich, stock saisi à la création seulement), catégories, utilisateurs (rôles, sans mot de passe), commandes en lecture seule avec badges d'origine du paiement (`FAKE-`, `MANUEL-`, `DEMO-`).
- Stock modifié uniquement par ajustement relatif (`StockService`), sans verrou optimiste (ADR 0005).
- Transitions `ship`, `cancel`, `refund` et paiement manuel (via `PaiementService::confirmer()`, référence `MANUEL-…`) par pages de confirmation protégées contre le CSRF.
- Suppression d'un produit commandé ou d'une catégorie non vide refusée côté serveur.
- Durcissement après audit : flashs échappés, journal d'audit (canal Monolog `admin`), identifiants non UUID en 404, limites d'image et de stock, slug de catégorie validé, comptages groupés.

## Raison

Étape 11 de `PLAN.md` : donner à l'administrateur la gestion du catalogue, des clients et des commandes sans contourner le workflow ni les protections de stock.

## Vérification

`verificateur` : OK (lint:container, lint:twig, lint:yaml, schema:validate sans `--skip-sync`, 255 tests, 749 assertions). Non vérifié : le CSRF des formulaires d'administration dans un vrai navigateur (le JavaScript n'est pas exécuté par les tests).

## Mémoire

`.claude/MEMORY.md` mis à jour (point de reprise, points ouverts).

## Message de commit proposé

```
feat: back-office EasyAdmin (catalogue, utilisateurs, commandes, stock, paiement manuel) et durcissement
```

# Mesure de performance « avant » refonte UX (lot 0)

Référence prise le 2026-12-13 sur la branche `feature/refonte-ux`, avant toute modification du lot 1 et suivants. Mesure faite par `bin/mesurer-perf.sh` (étiquette `avant-refonte-ux`), en lecture seule : ni code, ni configuration, ni base modifiés. Seul le cache Symfony est vidé pour les mesures à froid (comportement normal du script).

Commande :

```
PERF_PAGES="/connexion /catalogue?q=ocarina" bin/mesurer-perf.sh -e avant-refonte-ux
```

## Conditions

- URL `http://127.0.0.1:8000` (jamais `localhost`, qui ajoute ~210 ms sous Windows).
- Stack lancée depuis 4 à 5 jours (`DB_PORT=3307`), PHP 8.5.13, nginx 1.27, MariaDB 11.4.
- `APP_ENV=dev`, **`APP_DEBUG=true`**, profiler actif (non désactivé), Xdebug absent.
- Dépôt sur `D:\` monté en **9p** (bind mount `.:/var/www/html`) ; `vendor/` et `var/` dans des volumes Docker nommés (ext4), OPcache et realpath cache réglés (voir `docs/devops/performance-dev.md`).
- Base de démo : **18 produits**, 2 catégories (Ocarina, Pipeau).
- Visiteur anonyme, sans session, sans compression (`gzip=0`). 20 requêtes à chaud par page après 2 d'échauffement ; 3 essais à froid (cache vidé avant chaque série).
- Poste de développement partagé : bruit attendu du montage 9p (écarts de 10 à 20 % entre passages).
- `/admin` non mesuré : demande limitée aux pages publiques (sans session, simple redirection vers la connexion).

## À froid (cache vidé, 1re requête ; ms, TTFB / total)

| Page | Essais (TTFB / total) | HTTP | Octets |
|---|---|---|---|
| `/` | 7009/7071  7207/7274  7498/7560 | 200 | 73292 |
| `/catalogue` | 1610/1692  1903/1994  2107/2210 | 200 | 79337 |
| `/produit/01a255e6-8442-78e0-89e8-7de80779670f` | 1528/1625  1693/1757  1541/1616 | 200 | 78286 |
| `/panier` | 1739/1802  1778/1831  1705/1757 | 200 | 56784 |
| `/connexion` | 1602/1629  1597/1624  1671/1699 | 200 | 56664 |
| `/catalogue?q=ocarina` | 1736/1849  1780/1862  1932/2028 | 200 | 79782 |

La page `/` paie la recompilation du cache (première requête après `cache:clear --no-warmup`, ~7 s) ; les pages suivantes bénéficient du cache déjà reconstruit.

## À chaud (ms)

| Page | HTTP | Octets | TTFB médiane | TTFB p95 | Total médiane | Total p95 | Total min | Total max |
|---|---|---|---|---|---|---|---|---|
| `/` | 200 | 73292 | 1621 | 1773 | 1678 | 1838 | 1424 | 1954 |
| `/catalogue` | 200 | 79337 | 1580 | 1691 | 1650 | 1759 | 1448 | 1807 |
| `/produit/01a255e6-…-7de80779670f` | 200 | 78286 | 1501 | 1810 | 1560 | 1894 | 1297 | 1918 |
| `/panier` | 200 | 56784 | 1446 | 1762 | 1487 | 1803 | 1260 | 2338 |
| `/connexion` | 200 | 56664 | 1411 | 1521 | 1443 | 1552 | 1203 | 1553 |
| `/catalogue?q=ocarina` | 200 | 79782 | 1618 | 1691 | 1681 | 1768 | 1532 | 1802 |

## Lecture

- Toutes les pages sont à ~1,4 à 1,7 s de TTFB médian, quelle que soit leur complexité : le coût est dominé par le bind mount 9p et le mode debug (cause déjà documentée dans `docs/devops/performance-sylphea.md`), pas par les requêtes SQL.
- Cette référence sert de comparaison pour la mesure « après » (`docs/devops/mesures-perf/refonte-ux-apres.md`) : seuil d'acceptation du plan, pas de dégradation de plus de 10 % en variante A, à apprécier au regard du bruit ci-dessus.

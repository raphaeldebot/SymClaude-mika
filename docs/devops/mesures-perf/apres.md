# Mesures de performance APRÈS optimisation (LOT 4b)

Date : 2026-12-08. Branche `feature/refonte-sylphea`. Même protocole que `avant.md` (script `bin/mesurer-perf.sh`, `curl` vers `127.0.0.1`, 20 requêtes à chaud après 2 d'échauffement, 3 mesures à froid, mêmes 4 pages, mêmes id de produit). Conteneurs et volumes jetables, supprimés à la fin. Le code applicatif mesuré est celui du dépôt à cet instant (il inclut donc les corrections du N+1 faites avant ce lot ; seule la configuration nginx a été modifiée par ce lot).

Variantes réalisées (les variantes B et D de `avant.md` n'ont pas été refaites) :

| Variante | Mise en oeuvre |
|---|---|
| A. Stack actuelle (9p, dev + profiler) | `http://127.0.0.1:8000`, nginx rechargé avec la nouvelle `default.conf`. |
| C. Copie dans le conteneur, dev + profiler | volume jetable (copie du dépôt hors `vendor`, `var`, `.git`, `docs`, `tests`), `APP_ENV=dev APP_DEBUG=1`, nginx jetable avec `default.conf` (upstream renommé). Port 18002. |
| E. Copie, prod | idem, `APP_ENV=prod APP_DEBUG=0`, `asset-map:compile`, `cache:warmup`, `php-fpm -d opcache.validate_timestamps=0`, nginx jetable avec `prod.conf`. Port 18001. |

Même base de données (celle de la stack) pour les trois variantes. Chiffres en ms.

## Temps de réponse à chaud (TTFB médiane / p95 ; total médiane entre parenthèses)

| Page | A. 9p dev (avant LOT 0 -> maintenant) | C. Copie dev | E. Copie prod |
|---|---|---|---|
| `/` | 1 403 / 1 519 -> **1 686 / 1 841** (1 751) | 39 / 47 (51) | 22 / 34 (22) |
| `/catalogue` | 1 423 / 1 525 -> **1 647 / 1 813** (1 710) | 44 / 62 (57) | 21 / 29 (21) |
| `/produit/{id}` | 1 376 / 1 466 -> **1 632 / 1 758** (1 691) | 40 / 62 (54) | 21 / 25 (21) |
| `/panier` | 1 338 / 1 436 -> **1 704 / 2 592** (1 744) | 31 / 48 (42) | 16 / 26 (16) |

Pour comparaison, `avant.md` : C = 46, 37, 27, 20 ms ; E = 18, 23, 15, 10 ms.

Lecture honnête : **la stack actuelle (A) n'est pas plus rapide, elle est même 15 à 25 % plus lente qu'au LOT 0** (le 9p reste le facteur dominant ; le dépôt a grossi depuis : plus de fichiers CSS/JS/Twig à `stat` en debug, 9 nouveaux fichiers d'assets, et la machine n'était pas dans un état strictement identique). La variante C a gagné ou perdu quelques ms sans que ce soit significatif (pages un peu plus riches, +10 Ko de HTML). Ce lot ne touche pas le rendu PHP : il agit sur le poids transféré et le cache navigateur, pas sur le TTFB.

## À froid (TTFB de la 1re requête après `cache:clear --no-warmup`, 3 essais)

| Page | A | C | E |
|---|---|---|---|
| `/` | 7 025 / 6 503 / 6 649 | 1 482 / 948 / 1 102 | 1 450 / 559 / 646 |
| `/catalogue` | 1 778 / 1 686 / 1 704 | 75 / 70 / 71 | 53 / 52 / 56 |
| `/produit/{id}` | 1 570 / 1 588 / 1 546 | 95 / 71 / 66 | 81 / 41 / 42 |
| `/panier` | 2 047 / 1 586 / 1 571 | 123 / 59 / 52 | 61 / 33 / 92 |

La première page paie la reconstruction du conteneur Symfony (6 à 7 s sur 9p). Même réserve que `avant.md` pour E : OPcache sans revalidation conserve le conteneur compilé.

## Poids transféré par page (octets, HTML seul)

| Page | A. brut (profiler) | A. gzip | C. brut | C. gzip | E. brut | E. gzip |
|---|---|---|---|---|---|---|
| `/` | 73 210 | 14 013 | 73 345 | 14 019 | 32 648 | **6 072** |
| `/catalogue` | 78 378 | 14 103 | 78 530 | 14 101 | 37 834 | **6 109** |
| `/produit/{id}` | 78 244 | 14 336 | 78 296 | 14 337 | 37 610 | **6 367** |
| `/panier` | 56 671 | 11 746 | 56 676 | 11 750 | 15 989 | **3 821** |

Soit -81 % (dev, barre de debug comprise) et -81 % à -76 % (prod).

Ressources statiques de `/catalogue` (variante E, 30 fichiers versionnés lus dans le HTML, mesurés un par un avec et sans `Accept-Encoding: gzip`) :

| | Brut | gzip |
|---|---|---|
| JS + CSS | 352 746 | 94 618 (-73 %) |
| Total (JS, CSS, 2 polices, favicon, 1 miniature) | 448 329 | 190 030 (-58 %) |

Les polices woff2 (85 896 o) et les images webp ne sont pas compressées (déjà compressées, absentes de `gzip_types`).

## SQL (profiler, variante C, copie dev ; un profil par page)

| Page | LOT 0 : requêtes (distinctes) / SQL | Maintenant : requêtes (distinctes) / SQL |
|---|---|---|
| `/` | 7 (4) / 3,4 ms | **4 (4) / 2,0 ms** |
| `/catalogue` | 13 (5) / 6,6 ms | **5 (5) / 2,5 ms** |
| `/produit/{id}` | 2 (1) / 1,0 ms | 3 (3) / 1,3 ms |
| `/panier` | 0 | 1 / 0,4 ms |

Le N+1 `AddToCartButton` a disparu : `/catalogue` n'exécute plus 9 fois `WHERE p0_.id = ?` (5 requêtes toutes distinctes : pagination, produits, catégories, visuel de collection, filtre). La fiche produit passe de 2 à 3 requêtes (la requête n°2 est une sélection triée par disponibilité, probablement les « autres produits » ; pas de répétition) et `/panier` fait une requête de catégories (menu) : ce sont des ajouts de fonctionnalité, pas des N+1. Les durées SQL restent de l'ordre de 1 à 3 ms par page : Doctrine n'a jamais été le goulot.

## En-têtes constatés (`curl -I`)

| Chemin | Dev (A, `default.conf`) | Prod (E, `prod.conf`) |
|---|---|---|
| `/`, `/catalogue`, `/produit/{id}`, `/panier` | `Vary: Accept-Encoding`, `Content-Encoding: gzip` si demandé, `Cache-Control: max-age=0, must-revalidate, private` (inchangé) | idem, HSTS en plus |
| `/compte` (anonyme) | 302 `private, must-revalidate`, pas de gzip utile | idem |
| `/assets/<nom>-<hash>.js` ou `.css` | PHP (AssetMapper dev) : `Cache-Control: immutable, max-age=604800, public`, gzip appliqué par nginx | nginx statique : `Cache-Control: public, max-age=31536000, immutable`, gzip |
| `/assets/*.woff2` | PHP : `immutable, max-age=604800, public`, pas de gzip | `public, max-age=31536000, immutable`, pas de gzip |
| `/media/cache/<filtre>/x.webp` | `Expires` +30 j, `Cache-Control: max-age=2592000` puis `Cache-Control: public` (deux lignes), pas de gzip | idem + HSTS |
| `/media/cache/resolve/...` (miniature absente) | PHP : 302 `no-cache, private` (inchangé) | idem |
| `/uploads/products/*` | `Expires` +7 j, `Cache-Control: max-age=604800` (inchangé, sans `public`) | idem + HSTS |
| `/assets/inexistant.js` | sans objet | 404 nginx |
| `/_profiler/` | sans objet | 404 |

Les en-têtes de sécurité (X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, CSP et, en prod, HSTS) sont bien présents sur les réponses de `/assets/` et `/media/cache/` (répétés dans les `location`).

## Non mesuré

- **Lighthouse : non disponible, non exécuté** (même situation qu'au LOT 0 : pas d'outil ni de Chrome pilotable, installation non autorisée). Aucun score n'est donné.
- WSL natif : non mesuré (même obstacle qu'au LOT 0).
- Effet réel du cache navigateur (rechargement à froid contre à chaud) : seuls les en-têtes ont été vérifiés, pas le comportement d'un navigateur.

## État laissé

Conteneurs `perf-php`, `perf-phpdev`, `perf-nginx`, `perf-nginxdev` et volumes `perfapp`, `perfvar`, `perfappprod`, `perfvarprod` : supprimés. La stack de dev est inchangée, hormis `docker exec pipeaux-nginx-1 nginx -s reload` (nouvelle `default.conf`) ; la miniature `product_thumb/33912269bfc6.webp` a été générée dans `public/media/cache/` (dossier ignoré par git) lors d'un test de résolution Liip.

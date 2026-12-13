# Mesures de performance AVANT optimisation (LOT 0)

Date : 2026-12-08. Branche `feature/refonte-sylphea`. Aucune modification du code, de `compose.yaml`, de `docker/*` ni de `.env.dev` : tout a été mesuré avec des conteneurs jetables (supprimés à la fin) et le script `bin/mesurer-perf.sh`.

## Conclusion en trois lignes

1. **Le coût dominant est le bind mount 9p (`D:\` -> conteneur) combiné au mode debug de Symfony** : 1,4 s par page sur la stack actuelle, contre 20 à 50 ms pour exactement le même code posé sur le système de fichiers du conteneur (dev + profiler). Le même code en `prod` répond en 10 à 23 ms.
2. Doctrine n'est pas le problème : 0 à 13 requêtes par page, 0 à 7 ms de SQL au total. Il existe bien un N+1 (`AddToCartButton`, 1 requête par carte produit) mais il pèse moins de 4 ms.
3. Côté réseau : aucune compression gzip (195 Ko au lieu de 430 Ko de ressources sur `/catalogue`, 13 Ko au lieu de 71 Ko pour le HTML) et `/media/cache/` + `/assets/` statiques sans `Cache-Control`.

## Conditions de mesure

- Machine : Windows 11, Docker Desktop (WSL2), 12 cœurs logiques. PHP 8.5.13, nginx 1.27, MariaDB 11.4, 18 produits en base.
- Client : `curl` de Git Bash (Windows) vers les ports publiés. **Toujours `127.0.0.1`, jamais `localhost`** : sous Windows, `localhost` ajoute ~210 ms de connexion (`time_connect` 210 ms contre 1 ms, essai IPv6 puis repli IPv4). Mesure faite sur `/favicon.svg` : 215 ms contre 3 ms. Mes premières mesures (faites avec `localhost`) étaient donc faussées de +210 ms et ont été refaites ; elles ne sont pas reprises ici (à titre d'ordre de grandeur : 1 615 ms au lieu de 1 403 ms pour `/`).
- Pages : `/`, `/catalogue`, `/produit/01a255e6-8442-78e0-89e8-7de80779670f` (premier id lu en base), `/panier`. Visiteur anonyme, sans cookie.
- Chaud : 2 requêtes d'échauffement écartées, puis 20 mesurées ; médiane et p95 (rang 19 sur 20, donc proche du maximum). Froid : cache Symfony vidé par `cache:clear --no-warmup`, première requête de chaque page, 3 essais.
- Les valeurs sont en millisecondes (TTFB = `time_starttransfer`, total = `time_total`). Mesures prises une par une, sans autre charge volontaire (un autre processus de l'hôte écoute déjà sur le port 8001, d'où l'usage des ports 18001/18002).

### Comment les variantes ont été isolées (sans toucher aux fichiers permanents)

| Variante | Mise en oeuvre |
|---|---|
| A. Stack actuelle (dev + profiler, bind mount) | `http://127.0.0.1:8000`, rien de modifié. |
| B. Bind mount, `APP_DEBUG=0` | conteneur jetable `pipeaux-php` : dépôt monté en lecture seule, `vendor_data` réutilisé, `var/` dans un volume jetable, `APP_ENV=dev APP_DEBUG=0`, `APP_CACHE_DIR`/`APP_LOG_DIR` séparés. |
| C. Copie dans le conteneur, dev + profiler | volume jetable `perfapp` contenant une copie du dépôt (hors `vendor`, `var`, `.git`, `docs`, `tests`) : fichiers sur le disque du conteneur (pas de 9p). `APP_ENV=dev APP_DEBUG=1`. |
| D. Copie, dev sans profiler | idem C, mais dans la copie uniquement : `WebProfilerBundle` retiré de `config/bundles.php` et ses deux fichiers de config supprimés. (Pas de variable d'environnement possible : le profiler se règle par fichier de config.) |
| E. Copie, prod | `APP_ENV=prod APP_DEBUG=0`, `TRUSTED_HOSTS` et `APP_SECRET` en variables, `php-fpm -d opcache.validate_timestamps=0`, `asset-map:compile` et `cache:warmup` exécutés dans la copie. nginx jetable (conf copiée de `docker/nginx/default.conf`, upstream `perf-php`). |

Variables influentes à connaître : `APP_CACHE_DIR` et `APP_LOG_DIR` (cache et logs séparés du conteneur de dev), `MSYS_NO_PATHCONV` (voir « Pièges »).

**Impossible tel quel : la « prod sur bind mount »** (code lu depuis `D:\` en `APP_ENV=prod`). `asset-map:compile` écrit dans `public/assets/` du dépôt (ignoré par git mais écriture dans le dépôt, ce que la consigne interdit) ; sans ce dossier, les pages prod ne se construisent pas. La variante B (bind mount, `APP_DEBUG=0`) donne l'ordre de grandeur de ce que coûte le 9p hors debug.

## Résultats : temps de réponse (ms)

### À chaud (médiane / p95 du TTFB ; total médiane entre parenthèses)

| Page | A. Stack actuelle (9p, dev+profiler) | B. 9p, dev `APP_DEBUG=0` | C. Copie, dev+profiler | D. Copie, dev sans profiler | E. Copie, prod |
|---|---|---|---|---|---|
| `/` | **1 403 / 1 519** (1 460) | 284 / 385 | 46 / 80 (58) | 34 / 55 (34) | 18 / 23 (18) |
| `/catalogue` | **1 423 / 1 525** (1 491) | 318 / 360 | 37 / 56 (49) | 32 / 54 (32) | 23 / 42 (23) |
| `/produit/{id}` | **1 376 / 1 466** (1 408) | 255 / 317 | 27 / 43 (36) | 21 / 42 (21) | 15 / 35 (15) |
| `/panier` | **1 338 / 1 436** (1 364) | 233 / 274 | 20 / 44 (29) | 13 / 29 (13) | 10 / 12 (10) |

Min/max complets et CSV bruts : relançables avec `bin/mesurer-perf.sh -o fichier.csv` (les CSV ne sont pas versionnés).

Poids des réponses HTML : 67 à 71 Ko avec profiler (barre de debug injectée), 12 à 31 Ko sans.

### À froid (cache Symfony vidé ; TTFB de la 1re requête, 3 essais)

| Page | A. Stack actuelle | B. 9p `APP_DEBUG=0` (2 essais) | C. Copie dev+profiler | D. Copie dev sans profiler | E. Copie prod |
|---|---|---|---|---|---|
| `/` (paie la reconstruction du conteneur) | 6 072 / 6 132 / 6 303 | 6 059 / 5 557 | 1 289 / 674 / 711 | 671 / 648 / 663 | 424 / 20 (*) / 428 |
| `/catalogue` | 1 599 / 1 636 / 1 584 | 544 / 531 | 165 / 58 / 53 | 60 / 49 / 57 | 24 / 45 / 21 |
| `/produit/{id}` | 1 487 / 1 447 / 1 399 | 320 / 309 | 56 / 45 / 45 | 59 / 37 / 48 | 37 / 15 / 37 |
| `/panier` | 1 538 / 1 470 / 1 457 | 316 / 319 | 43 / 39 / 36 | 35 / 27 / 51 | 10 / 13 / 32 |

(*) Valeur non fiable : avec `opcache.validate_timestamps=0`, OPcache garde le conteneur compilé en mémoire même après `cache:clear` ; seuls les essais 1 et 3 mesurent vraiment une reconstruction. Après un redémarrage de php-fpm, le premier appel de `/` en prod coûte environ 0,4 s. Seule la première page paie la reconstruction du conteneur (6 s sur 9p, 0,4 à 1,3 s sur disque du conteneur) ; les suivantes retrouvent leur régime normal.

## Ventilation (page par page, profiler Symfony, `bin/console` lisant les profils)

### Doctrine, Twig, requête totale

Chaque cellule : stack actuelle (A) / copie sur disque du conteneur (C).

| Page | Requêtes SQL (distinctes) | Temps SQL cumulé | Rendu Twig | Durée de requête (profiler) | Initialisation noyau |
|---|---|---|---|---|---|
| `/` | 7 (4) | 3,0 / 3,4 ms | **743** / 12 ms | 1 389 / 35 ms | 562 / 6 ms |
| `/catalogue` | 13 (5) | 5,1 / 6,6 ms | **828** / 20 ms | 1 409 / 42 ms | 482 / 5 ms |
| `/produit/{id}` | 2 (1) | 0,6 / 1,0 ms | **746** / 7 ms | 1 309 / 29 ms | 491 / 5 ms |
| `/panier` | 0 | 0 | **707** / 4 ms | 1 270 / 22 ms | 493 / 7 ms |

Lecture : la base de données ne coûte rien (la même base sert A et C, 3 à 7 ms dans les deux cas). L'écart entre A et C porte sur le **rendu Twig** (+700 ms : en debug, Twig revérifie la fraîcheur de chaque gabarit par un `stat` sur le 9p, et AssetMapper relit les fichiers de `assets/` pour calculer les empreintes dans `base.html.twig`) et sur **l'initialisation du noyau** (+~490 ms : le conteneur de debug vérifie la fraîcheur de tous ses fichiers de ressources). Ligne de temps du profiler pour `/catalogue` sur la stack actuelle : `base.html.twig` 871 ms, `catalogue/liste.html.twig` 873 ms (incluant `base`), `_carte_produit.html.twig` 75 ms, `kernel.request` 34 ms ; sur la copie : `base.html.twig` 19 ms, `_carte_produit` 14 ms dont `AddToCartButton.html.twig` 7 ms, Doctrine 6 ms.

Les variantes B (9p sans debug) montrent le reliquat du 9p seul : 230 à 320 ms (OPcache `revalidate_freq=2` fait des `stat` sur 9p, lecture du cache). Découpage approximatif d'un chargement actuel de `/catalogue` : ~1 100 ms dus au mode debug sur 9p, ~270 ms au 9p hors debug, ~30 ms de travail applicatif réel. Les tests de la suite, qui tournent aussi sur ce 9p, sont affectés de la même façon.

### Session

Aucun cookie de session (`PHPSESSID`) n'est émis sur `/`, `/catalogue`, `/panier` pour un visiteur anonyme (la session n'est démarrée qu'à l'écriture/lecture : panier non vide, CSRF, connexion). Son coût sur ces pages est donc nul ; il n'a pas été mesuré avec un panier rempli ni sur `/connexion` (non demandé dans les pages de référence : à faire si besoin avec `PERF_PAGES="/connexion"`).

### Génération Liip : froid contre chaud (copie, cache `public/media/cache` purgé dans la copie)

- La page `/catalogue` elle-même ne génère rien : sur un cache vide, `getBrowserPath()` renvoie des URL `/media/cache/resolve/...` (9 images de la page), coût inchangé (34 ms).
- Première requête d'une image (`/media/cache/resolve/product_thumb/x.webp`, 302 puis fichier généré) : **66 à 100 ms** par image `product_thumb` (≈ 3 Ko), environ **104 à 115 ms** par image `product_medium` (6 à 9 Ko). Ces images passent par PHP (GD) et par le suivi de la redirection.
- Ensuite : fichier statique servi par nginx en **~3 ms** (2 à 3 Ko pour une miniature).
- Sur la stack actuelle (9p + debug), la même résolution passe par un noyau Symfony en debug : le 302 `resolve` met la route Liip dans le profiler (cookie `sf_redirect`) et coûte environ une page (~1,4 s, non mesuré image par image).
- Nota : un lot de 9 miniatures froides sur une page de catalogue = 9 requêtes PHP supplémentaires (~0,7 s cumulés sur disque rapide, parallélisables dans le navigateur ; plusieurs secondes sur la stack actuelle).

### Poids des ressources de `/catalogue` : sans et avec gzip

Mesuré en comparant nginx sans gzip (conf actuelle) et un nginx jetable avec `gzip on` (niveau 5, `gzip_min_length 256`, types texte), sur les mêmes fichiers ; la stack actuelle ne compresse rien (en-tête `Content-Encoding` absent).

| Ressource | Brut | gzip |
|---|---|---|
| HTML `/catalogue` (avec barre debug) | 71 488 o | 13 227 o |
| JS + CSS (21 fichiers, dont Turbo 94 Ko, Live 97 Ko) | 321 577 o | 86 107 o |
| Polices woff2 (Cormorant 37,6 Ko, Inter 48,3 Ko) | 85 896 o | 85 896 o (déjà compressées) |
| Miniatures `product_thumb` (9) | 22 414 o | 22 414 o (webp) |
| Total ressources hors HTML (JS, CSS, polices, miniatures, favicon) | 430 352 o | 194 711 o |

Soit -55 % sur les ressources et -81 % sur le HTML. Les images `product_medium` du `srcset` (600w) pèsent 6 à 9 Ko chacune à froid et ne sont chargées que si le navigateur les choisit. Les originaux dans `/uploads/products/` ne sont pas servis par cette page.

### En-têtes `Cache-Control` actuels

| Chemin | Qui sert | En-têtes constatés |
|---|---|---|
| `/assets/*` en dev | PHP (AssetMapper, `X-Assets-Dev: 1`, car `public/assets/` n'existe pas) | `Cache-Control: immutable, max-age=604800, public` + `ETag`. Chaque asset coûte une requête PHP complète (profiler inclus) : 18 JS/CSS/polices par page en dev. |
| `/assets/*` si `public/assets/` est compilé (cas prod, mesuré sur la copie) | nginx statique | **aucun** `Cache-Control` ni `Expires` ; seulement `ETag` et `Last-Modified` : le navigateur doit revalider ou deviner. Les fichiers portant un hash dans leur nom pourraient être `immutable` un an. |
| `/media/cache/*` | nginx statique | **aucun** `Cache-Control` ni `Expires` ; `ETag` + `Last-Modified` seulement. |
| `/media/cache/resolve/*` | PHP (Liip) | 302, `Cache-Control: no-cache, private` (normal). |
| `/uploads/products/*` | nginx | `Cache-Control: max-age=604800` + `Expires` (7 j) : seul chemin avec un cache explicite. |
| Pages HTML | PHP | `Cache-Control: max-age=0, must-revalidate, private`. |

## Requêtes SQL exécutées sur `/catalogue` (preuve du N+1 `AddToCartButton`)

13 requêtes, 5 textes SQL distincts. Relevé du profiler (copie, variante C) ; les paramètres ne sont pas conservés par le profiler, mais les 9 dernières requêtes sont strictement identiques et ne diffèrent que par l'id lié.

| N° | Durée | SQL (abrégé) |
|---|---|---|
| 1 | 0,71 ms | `SELECT c0_.id … COUNT(p1_.id) … FROM category c0_ INNER JOIN product p1_ ON … AND p1_.is_active = 1 GROUP BY c0_.id ORDER BY c0_.name` (filtre de catégories) |
| 2 | 0,39 ms | `SELECT category_id, image_filename FROM (SELECT … ROW_NUMBER() OVER (PARTITION BY category_id …) AS rang FROM product WHERE is_active = 1 AND image_filename IS NOT NULL) t WHERE rang = 1` (visuel de collection) |
| 3 | 0,43 ms | `SELECT COUNT(*) AS dctrn_count FROM (SELECT DISTINCT id_0 FROM (SELECT p0_.id … FROM product p0_ INNER JOIN category c1_ … WHERE p0_.is_active = 1 …))` (pagination) |
| 4 | 1,25 ms | `SELECT p0_.id … c1_.id … FROM product p0_ INNER JOIN category c1_ ON p0_.category_id = c1_.id WHERE p0_.is_active = 1 ORDER BY p0_.created_at DESC, p0_.id DESC LIMIT 9` (les 9 produits de la page) |
| 5 à 13 | 0,37 à 0,54 ms chacune | `SELECT p0_.id AS id_0, p0_.name …, p0_.category_id AS category_id_15 FROM product p0_ INNER JOIN category c1_ ON p0_.category_id = c1_.id WHERE p0_.is_active = 1 AND p0_.id = ?` **neuf fois** : une par carte produit, déclenchée par le montage de `components/AddToCartButton` (le composant recharge le produit par son id alors que la carte l'a déjà chargé via la requête n° 4). |

C'est le N+1 : 9 requêtes (une par produit affiché) au lieu de 0. Coût mesuré : 3,9 ms de SQL cumulé sur 6,7 ms et `AddToCartButton.html.twig` 7 ms de rendu sur 14 ms pour les cartes (copie, dev). Le même motif apparaît sur `/` (4 requêtes `WHERE p0_.id = ?`, une par produit mis en avant) et sur `/produit/{id}` (la requête d'id est exécutée 2 fois : contrôleur + composant). Avec 18 produits et 9 par page, l'effet reste faible aujourd'hui, mais il est proportionnel au nombre de cartes par page.

Source : `docker exec … php /tmp/profil.php <token> --sql`, script jetable lisant `Profiler::loadProfile()` (non versionné). `Doctrine` est exclu du journal de dev (`!doctrine` dans `monolog.yaml`), d'où le recours au profiler ; aucun journal SQL permanent n'a été activé.

## Lighthouse

**Non disponible et non exécuté** : ni `lighthouse` ni Chrome pilotable dans le PATH de cette machine (Node/npm sont présents, mais l'installation de Lighthouse n'est pas autorisée par la mission et aucun score n'est donc donné). À faire séparément par le propriétaire du poste (Chrome DevTools, onglet Lighthouse, sur `http://127.0.0.1:8000` en prenant garde à la barre de debug qui fausse le poids) ou après installation explicite.

## WSL natif

**Non mesuré (obstacle).** La distribution `Ubuntu` est arrêtée, `docker` n'y est pas intégré, et le chemin `/home/webdev/TP-WEB2026-Symfony-With-Claude` n'existe pas (le dépôt n'est que sous `D:\`). Mesurer en WSL natif imposerait de cloner ou copier le dépôt, c'est-à-dire de créer un second dépôt : hors périmètre. Les variantes C, D et E (code sur le disque du conteneur, ext4 virtuel) en donnent un bon substitut : un dépôt dans le système de fichiers WSL monté dans Docker serait au même régime que ces mesures (à confirmer par un essai réel : le comportement d'un bind mount WSL -> conteneur n'est pas strictement identique à celui d'une copie dans le conteneur).

## Pièges rencontrés pendant les mesures

- `localhost` ajoute ~210 ms (voir plus haut) : utiliser `127.0.0.1`.
- Sous Git Bash, avec `MSYS_NO_PATHCONV=1` exporté, `curl -o /dev/null` écrit dans `C:\dev\null`, échoue (code 23) et affiche `size_download` = 0 avec un code HTTP 200 : ce n'est pas un défaut du serveur. Ne pas exporter cette variable pour lancer `bin/mesurer-perf.sh` (elle n'est utile que pour les commandes `docker exec ... /chemin`).
- Un `docker run` jetable doit patienter ~10 s avant la première mesure (résolution DNS Docker de nginx, `valid=10s`).
- Le port 8001 de l'hôte est déjà occupé par un autre processus : les conteneurs de test utilisaient 18001 et 18002.
- `bin/mesurer-perf.sh` vide le cache avec `cache:clear --no-warmup` dans le conteneur `php` de la stack : à adapter par `PERF_CLEAR_CMD` pour un autre conteneur.

## Utiliser le script

```
bin/mesurer-perf.sh                          # stack actuelle, 20 requêtes à chaud, 3 essais à froid
bin/mesurer-perf.sh -c 0 -o mesures.csv      # chaud seulement, avec CSV
PERF_GZIP=1 bin/mesurer-perf.sh -u http://127.0.0.1:8000
PERF_CLEAR_CMD='docker exec perf-php php bin/console cache:clear --no-warmup' bin/mesurer-perf.sh -u http://127.0.0.1:18001
```

Le script est en lecture seule (hors vidage du cache pour le froid).

## État laissé

Conteneurs `perf-php` et `perf-nginx`, volumes `perfapp` et `perfvar` : supprimés. Fichiers temporaires du conteneur `php` (`/tmp/profil.php`, `/tmp/events.php`) supprimés. Le cache de dev de la stack actuelle a été vidé puis reconstruit par les mesures ; des profils de requêtes se sont accumulés dans le volume `var_data` (inoffensifs). Fichiers du dépôt : `bin/mesurer-perf.sh` et ce rapport seulement.

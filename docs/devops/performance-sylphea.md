# Performance de la boutique Sylphéa : rapport avant / après

Branche `feature/refonte-sylphea`, 2026-12-08. Chiffres détaillés : [mesures-perf/avant.md](mesures-perf/avant.md) (LOT 0) et [mesures-perf/apres.md](mesures-perf/apres.md) (LOT 4b). Mesures reproductibles avec `bin/mesurer-perf.sh`. Réglages historiques du dev : [performance-dev.md](performance-dev.md).

## Conditions

Windows 11, Docker Desktop (WSL2), 12 cœurs logiques, PHP 8.5, nginx 1.27, MariaDB 11.4, 18 produits. `curl` vers `127.0.0.1` (jamais `localhost` : +210 ms sous Windows). Trois variantes, avec des conteneurs et volumes jetables supprimés ensuite : A = stack actuelle (dépôt sur `D:\` en bind mount 9p, dev + profiler), C = copie du dépôt dans le système de fichiers du conteneur (dev + profiler), E = copie, `APP_ENV=prod`, assets compilés.

## Ce que ce lot a changé

Uniquement la configuration nginx (`docker/nginx/default.conf` pour le dev, `docker/nginx/templates/default.conf.template` (ex-`prod.conf`) gabarit de préproduction) :

1. **gzip** dans les deux : `gzip on`, `gzip_vary on`, niveau 5, `gzip_min_length 256`, types `text/css`, `text/plain`, `text/javascript`, `application/javascript`, `application/json`, `image/svg+xml` (+ `text/html`, compressé d'office par nginx : l'ajouter à `gzip_types` n'est pas nécessaire). `text/javascript` a été ajouté à la liste demandée : c'est le type que nginx 1.27 et AssetMapper émettent pour `.js` (mesuré en dev : `text/javascript`, en prod `application/javascript` d'après `mime.types` : les deux sont donc listés). Pas de brotli, pas de module externe.
2. **`/assets/`, prod seulement** : `Cache-Control: public, max-age=31536000, immutable` (noms de fichiers avec hash AssetMapper), `try_files $uri =404`. Le dev est inchangé : AssetMapper sert déjà ses fichiers avec `immutable, max-age=604800`.
3. **`/media/cache/`, dev et prod** : `expires 30d` + `Cache-Control: public` (miniatures Liip, nom stable, donc TTL modéré et pas `immutable`). `try_files $uri /index.php$is_args$args` et non `=404` : une miniature absente doit être générée par PHP (`/media/cache/resolve/...`), vérifié (302 puis fichier statique). Le nginx émet deux lignes `Cache-Control` (`max-age=...` par `expires`, puis `public`) : valide, les caches les fusionnent.
4. `/uploads/products/` conservé (`expires 7d`, sans `public`).
5. Les en-têtes de sécurité sont répétés dans chaque `location` qui ajoute un `add_header` (sinon nginx n'hérite plus ceux du `server`). Vérifié avec `curl -I` sur chaque type de ressource.

Aucune page HTML n'a de cache public : toutes gardent `Cache-Control: max-age=0, must-revalidate, private` (vérifié sur `/`, `/catalogue`, `/panier`, `/compte` en dev et en prod).

### Limites de débit

- Recherche (`?q=`, limiteur `recherche`) : 300 requêtes par minute et par IP, fenêtre glissante ; au-delà, 429 en texte brut avec `Retry-After`. Les listes sans `q` ne sont jamais limitées.
- Inscription (`inscription`, `inscription_invalide`) : voir `config/packages/framework.yaml`.
- Clé de limiteur : `App\Service\CleLimiteur::depuisIp()` (IPv4 exacte, IPv6 réduite à son préfixe /64, IPv6 mappée IPv4 ramenée à l'IPv4, IP absente ou invalide = `inconnue`). Derrière un proxy, l'IP réelle suppose `SYMFONY_TRUSTED_PROXIES` correct.
- `default.conf.template` (préproduction) : `gzip_proxied any;` pour que la compression s'applique aussi derrière un proxy TLS (qui ajoute l'en-tête `Via`).

### gzip et BREACH : décision

gzip est activé sur le HTML. L'attaque BREACH exige un secret répété dans le corps de la réponse **et** une entrée de l'attaquant reflétée dans la même réponse. Ici le CSRF est sans état (`config/packages/csrf.yaml`) : le corps HTML ne contient que la valeur fixe `csrf-token` (`<input name="_csrf_token" value="csrf-token" data-controller="csrf-protection">`, vérifié sur `/connexion` : identique d'une requête à l'autre) ; le vrai jeton est généré côté navigateur et envoyé par cookie et en-tête, il n'est jamais dans le corps. Le seul autre secret signé présent dans une page est la somme de contrôle des composants Live, qui n'est pas un jeton d'authentification. Risque jugé non réel, donc pas d'exclusion de pages. **À revoir** si un jeton secret (CSRF avec état, jeton d'API) apparaît un jour dans le corps d'une page.

## Résultats

### Temps de réponse à chaud (TTFB médiane, ms)

| Page | A, LOT 0 | A, maintenant | C | E |
|---|---|---|---|---|
| `/` | 1 403 | 1 686 | 39 | 22 |
| `/catalogue` | 1 423 | 1 647 | 44 | 21 |
| `/produit/{id}` | 1 376 | 1 632 | 40 | 21 |
| `/panier` | 1 338 | 1 704 | 31 | 16 |

p95 et mesures à froid dans `apres.md`. **Le TTFB n'a pas été amélioré par ce lot (il ne devait pas l'être), et la stack actuelle mesure 15 à 25 % de plus qu'au LOT 0** : ne pas l'attribuer à nginx (en prod E, gzip ajoute 0 à 3 ms de TTFB ; en dev C, la série avec gzip est 14 à 17 ms plus lente (`C-gzip` 45 à 59 ms contre 31 à 44) pour 73 Ko compressés, écart que je n'explique pas avec certitude et que je n'ai pas rejoué ; la série gzip de A est de toute façon dans le bruit du 9p). Causes plausibles non isolées : le dépôt a grossi (plus de fichiers à `stat` sur 9p en debug) et l'état de la machine n'était pas strictement identique. Aucun chiffre de cause n'est avancé.

### SQL

Le N+1 `AddToCartButton` a disparu : `/catalogue` passe de 13 requêtes (9 identiques) à 5 requêtes toutes distinctes, `/` de 7 à 4. `/produit/{id}` passe de 2 à 3 et `/panier` de 0 à 1 (requêtes fonctionnelles, pas des N+1). SQL cumulé : 1 à 3 ms par page.

### Poids transféré

| Page (HTML) | brut dev | gzip dev | brut prod | gzip prod |
|---|---|---|---|---|
| `/` | 73 210 | 14 013 | 32 648 | 6 072 |
| `/catalogue` | 78 378 | 14 103 | 37 834 | 6 109 |
| `/produit/{id}` | 78 244 | 14 336 | 37 610 | 6 367 |
| `/panier` | 56 671 | 11 746 | 15 989 | 3 821 |

Ressources de `/catalogue` (30 fichiers) : 448 329 o -> 190 030 o (-58 %) ; JS + CSS : 352 746 -> 94 618 o (-73 %). Les polices woff2 (85 896 o) sont déjà compressées : elles pèsent désormais près de la moitié de ce qui reste, mais sont `immutable` un an en prod.

### Objectifs

Aucun objectif chiffré n'a été fourni avec cette mission : je ne déclare donc rien « atteint » ou « manqué ». Constat brut : en prod (E) et sur disque du conteneur (C), les 4 pages répondent en 16 à 44 ms de TTFB médian et 4 à 14 Ko transférés ; sur la stack de dev actuelle, 1,6 à 1,7 s par page (hors de tout objectif raisonnable de réactivité, mais c'est un défaut du poste de dev, pas de l'application).

## Obstacles

- **Lighthouse indisponible** (ni outil, ni Chrome pilotable, installation non autorisée) : aucun score.
- Mesure en WSL natif impossible (dépôt absent de la distribution) : non mesuré.
- `MSYS_NO_PATHCONV=1` casse `curl -o /dev/null` sous Git Bash (code 23) : ne pas l'exporter pour mesurer.
- Les profils du profiler ne s'interrogent que dans la variante dev ; les requêtes SQL de A n'ont pas été relues séparément (même code que C).

## Recommandations

1. **Cause racine du temps de réponse en dev : bind mount 9p + `APP_DEBUG=1`.** Mesuré : 1,6 s sur la stack actuelle contre 40 ms pour le même code en dev sur disque du conteneur, et 20 ms en prod. Le choix revient à l'utilisateur ; deux options :
   - **Déplacer le dépôt dans WSL natif** (`/home/<utilisateur>/...`, comme le décrit le §2.3 de `CLAUDE.md`) : supprime le 9p sans changer la config applicative. Non mesuré ici (le chemin n'existe pas), mais c'est le régime des variantes C/E. Coût : travailler via `\\wsl.localhost\...`, git depuis WSL.
   - **`APP_DEBUG=0` en dev** (variante B de `avant.md` : ~230 à 320 ms sur 9p) : gain d'un facteur 5 sans déplacer le dépôt, mais on perd la barre de debug, les messages d'erreur détaillés et le rechargement automatique du cache de configuration/gabarits (`cache:clear` après chaque modification).
   Les deux se cumulent.
2. **Préproduction** : brancher `prod.conf` ; `bin/console asset-map:compile` au déploiement (sans `public/assets/`, le `location /assets/` renvoie 404 car il n'a volontairement pas de repli PHP) ; `opcache.validate_timestamps=0` et `php.ini-production`.
3. **Polices** : 86 Ko incompressibles ; pas de sous-ensemble nécessaire pour l'instant (préchargées, `immutable` en prod).
4. **Miniatures Liip** : la première requête d'une miniature coûte 66 à 115 ms (GD, PHP). Préchauffer le cache après import ou chargement des fixtures (`liip:imagine:cache:warmup` si disponible) éviterait ces requêtes PHP au premier visiteur ; non fait.
5. En dev, les assets sont servis par PHP (une requête PHP chacun) : en 9p, c'est une des raisons de la lenteur perçue ; la recommandation 1 la résout aussi.

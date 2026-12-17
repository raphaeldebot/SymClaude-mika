# Mesure de performance « après » refonte UX (lot 17, partie performance)

Mesure prise le 2026-12-14 sur la branche `feature/refonte-ux`, après les lots de refonte, à comparer à la référence `avant-refonte-ux.md` (2026-12-13). Faite en lecture seule : ni code, ni configuration, ni base modifiés (seul le cache Symfony est vidé pour les mesures à froid, comportement normal de `bin/mesurer-perf.sh`). Debug et profiler laissés actifs.

Commande (identique à la référence, étiquette `apres-refonte-ux`) :

```
PERF_N=20 PERF_FROIDS=3 PERF_PAGES="/connexion /catalogue?q=ocarina" bin/mesurer-perf.sh -e apres-refonte-ux
```

## Conditions

- Mêmes que la référence : `http://127.0.0.1:8000`, `APP_ENV=dev`, `APP_DEBUG=true`, profiler actif, dépôt sur `D:\` en 9p, `vendor/` et `var/` en volumes nommés, visiteur anonyme, sans gzip, 18 produits, 2 catégories.
- Stack levée depuis 5 jours (`DB_PORT=3307`) ; seul le service `worker` a redémarré (il y a ~25 min). Avant la mesure : aucun `phpunit`/`composer` en cours, charge des conteneurs au repos (CPU < 2 %), les seuls autres conteneurs étant ceux de la stack plus un `open-webui` inactif (0,16 % CPU).
- Les commandes ont été lancées depuis Git Bash côté Windows (`docker` n'est pas disponible dans la distribution WSL) ; sans incidence sur les temps, qui sont mesurés par `curl` vers `127.0.0.1:8000`.
- Bruit attendu du montage 9p : 10 à 20 % entre passages (déjà noté dans la référence). Une seule passe a été faite de chaque côté : voir les réserves.

## Comparatif avant / après (à chaud, 20 requêtes, ms)

| Page | Octets avant → après | TTFB méd. avant → après | Total méd. avant → après | Total p95 avant → après |
|---|---|---|---|---|
| `/` | 73292 → 80056 (+9 %) | 1621 → 1876 (**+16 %**) | 1678 → 1936 (**+15 %**) | 1838 → 2081 (**+13 %**) |
| `/catalogue` | 79337 → 87974 (+11 %) | 1580 → 1903 (**+20 %**) | 1650 → 2007 (**+22 %**) | 1759 → 2144 (**+22 %**) |
| `/produit/{id}` | 78286 → 82861 (+6 %) | 1501 → 1831 (**+22 %**) | 1560 → 1892 (**+21 %**) | 1894 → 2068 (+9 %) |
| `/panier` | 56784 → 61506 (+8 %) | 1446 → 1772 (**+23 %**) | 1487 → 1805 (**+21 %**) | 1803 → 1875 (+4 %) |
| `/connexion` | 56664 → 60923 (+8 %) | 1411 → 1836 (**+30 %**) | 1443 → 1866 (**+29 %**) | 1552 → 2008 (**+29 %**) |
| `/catalogue?q=ocarina` | 79782 → 88726 (+11 %) | 1618 → 2027 (**+25 %**) | 1681 → 2150 (**+28 %**) | 1768 → 2362 (**+34 %**) |

En gras : au-dessus du seuil d'alerte du plan (+10 %).

### À froid (cache vidé, 1re requête, TTFB ms ; moyenne des 3 essais)

| Page | Avant | Après | Écart |
|---|---|---|---|
| `/` (paie la recompilation du cache) | 7238 | 7919 | +9 % |
| `/catalogue` | 1873 | 2139 | +14 % |
| `/produit/{id}` | 1587 | 1953 | +23 % |
| `/panier` | 1741 | 1938 | +11 % |
| `/connexion` | 1623 | 1920 | +18 % |
| `/catalogue?q=ocarina` | 1816 | 2084 | +15 % |

## Pages et composants non mesurés « avant » (valeurs de référence pour la suite)

15 requêtes après 2 d'échauffement, visiteur anonyme, ms.

| Cible | HTTP | Octets | TTFB méd. | TTFB p95 | Total méd. |
|---|---|---|---|---|---|
| `/guide` | 200 | 62496 | 1889 | 2102 | 1918 |
| `/catalogue/categorie/ocarina` | 200 | 88728 | 2167 | 2347 | 2296 |
| `/admin` (anonyme → redirection vers `/connexion`) | 302 | 370 | 894 | 978 | 894 |
| Live `RechercheEntete` (POST, `updated={"q":"ocar"}`) | 200 | 9215 | 806 | 961 | 894 |
| Live `CatalogueProduits` (POST, `updated={"q":"ocarina"}`) | 200 | 28295 | 890 | 954 | 992 |

Notes de méthode : les rendus Live passent en POST (méthode par défaut du contrôleur Stimulus) avec les en-têtes `X-Requested-With: XMLHttpRequest` et `Accept: application/vnd.live-component+html`, corps `data={"props":<props du HTML de /catalogue>,"updated":{...}}` en `application/x-www-form-urlencoded`. Un GET renvoie 405 et un POST JSON 400 : seule cette forme reproduit la requête réelle. La recherche prédictive répond donc en ~0,8 s (le noyau en debug coûte ~0,9 s, voir ci-dessous) : l'utilisateur perçoit le délai de saisie (300 ms de debounce) plus ce temps.

## Requêtes SQL (profiler Symfony, panneau `db`, une requête par page)

| Page | Requêtes | Instructions distinctes | Temps SQL cumulé |
|---|---|---|---|
| `/` | 4 | 4 | 1,8 ms |
| `/catalogue` | 6 | 6 | 2,7 ms |
| `/catalogue?q=ocarina` | 6 | 6 | 2,8 ms |
| `/catalogue/categorie/ocarina` | 7 | 7 | 2,6 ms |
| `/produit/{id}` | 3 | 3 | 1,3 ms |
| `/guide`, `/panier`, `/connexion` | 1 | 1 | 0,3 à 0,5 ms |
| `/admin` (anonyme) | 0 | 0 | 0 ms |
| Live `RechercheEntete` | 2 | 2 | 1,0 ms |
| Live `CatalogueProduits` | 3 | 3 | 1,4 ms |

Aucun N+1 : le nombre de requêtes est constant et indépendant du nombre de produits affichés, aucune instruction n'est répétée (requêtes distinctes = requêtes totales). Le SQL pèse 0,3 à 3 ms sur 1,8 à 2,3 s : il n'est pas en cause. Le contrôle de `/admin` n'a pu porter que sur la redirection anonyme : l'interface connectée (créer une session) n'a pas été mesurée pour rester en lecture seule ; ses N+1 éventuels restent à vérifier avec une session administrateur.

## Poids de l'accueil `/` (visiteur anonyme)

Pas de mesure « avant » des ressources ; seul le HTML est comparable (73 292 → 80 056 octets, +9 %).

- Requêtes HTTP au chargement : **~30** = 1 document, 6 feuilles CSS (jetons, base, composants, pages, animations, live), 15 modules JS préchargés/chargés (app, stimulus, turbo, live, 6 contrôleurs), 2 polices woff2, 5 miniatures WebP distinctes (6 `<img>`, toutes `loading="lazy"`, dimensions `width`/`height` renseignées), favicon.
- CSS : 87 Ko bruts, **20,6 Ko gzip** ; JS : 266 Ko bruts, **70 Ko gzip** (dont Turbo 26 Ko, Live 22 Ko, Stimulus 12 Ko en gzip) ; polices : 86 Ko (déjà compressées) ; miniatures : ~13 Ko ; HTML : 15,6 Ko en gzip (80 Ko brut).
- Total transféré avec gzip : **~206 Ko**, ~533 Ko décompressé. Les statiques sont servis gzippés par nginx avec `Cache-Control: immutable, max-age=604800` (mesures du script faites sans gzip pour rester comparables).
- Le script de repli `es-module-shims` vient de `ga.jspm.io` (polyfill de l'importmap d'AssetMapper, injecté seulement si le navigateur ne gère pas les importmaps) : ne s'exécute pas sur un navigateur récent.

## Analyse

1. **Toutes les pages mesurées dépassent +10 % en médiane**, de +15 % (`/`) à +30 % (`/connexion`) en TTFB. C'est une régression au sens du seuil du plan, à confirmer : voir réserves.
2. Le coût est **uniforme et ne suit pas la complexité de la page** : `/connexion` (1 requête SQL, quasi inchangée dans son contenu) augmente autant (+30 %) que `/catalogue` (+20 %). Cela évoque soit un surcoût commun du gabarit de base (en-tête avec `RechercheEntete` et `CartCounter` rendus à chaque page : +4 à +9 Ko de HTML, deux composants Live de plus, Twig/appels de composants en debug), soit une dérive de l'environnement (9p, charge Docker Desktop) entre les deux jours. Une passe unique ne permet pas de les départager ; l'écart de 10 à 20 % entre passages est documenté dans la référence.
3. Le noyau seul coûte déjà **~0,9 s** (`/admin` anonyme : redirection de sécurité sans SQL, 894 ms ; un rendu Live : 0,75 à 0,9 s). Plus de la moitié du temps d'une page ordinaire est donc du démarrage Symfony en debug sur 9p, pas du rendu.
4. Pas de N+1, SQL négligeable (< 3 ms par page), HTML +6 à +11 %, charge front modeste (~206 Ko gzip, ~30 requêtes).

## Recommandations

- **Confirmer ou infirmer la régression** : refaire une passe `avant`/`après` consécutive sur la même session de travail (par exemple `git stash`/commit de référence mesuré juste avant, sans modifier ce dépôt), car l'écart de bruit est du même ordre que le seuil. Deux passes alternées donneraient une médiane robuste.
- **Mesurer le coût du debug sans le changer ici** : lancer la même commande sur un conteneur éphémère `APP_DEBUG=0` (le script accepte `PERF_URL` et `PERF_CLEAR_CMD` pour un conteneur isolé), ou temporairement sur un clone ; l'ordre de grandeur attendu du profiler et du conteneur recompilé est de plusieurs centaines de millisecondes par page. C'est le levier le plus probable, avec le déplacement du dépôt dans WSL natif (décision toujours ouverte dans `docs/devops/performance-sylphea.md`).
- Si la régression se confirme, regarder d'abord le gabarit de base : `RechercheEntete` et `CartCounter` sont rendus sur chaque page ; leur rendu initial pourrait être allégé (profil Twig du profiler, section « Twig »).
- Décider d'un seuil par rapport à un environnement de mesure stable (`APP_DEBUG=0`, hors 9p) plutôt que par rapport au poste de dev : les chiffres du poste de dev servent aux tendances, pas aux seuils d'acceptation.
- Mesurer `/admin` connecté et les parcours panier/commande avec une session, en lot dédié.

## Réserves

- Une seule passe de 20 requêtes par page de chaque côté, sur deux jours différents ; les écarts de +4 à +34 % se situent à la limite du bruit documenté pour les plus faibles, mais l'ordre de grandeur uniforme (+15 à +30 %) est cohérent d'une page à l'autre.
- Le poids des ressources et le nombre de requêtes HTTP n'ont pas de point « avant » : seule l'évolution du HTML est comparable.
- `/admin` n'a été mesuré qu'en redirection anonyme.

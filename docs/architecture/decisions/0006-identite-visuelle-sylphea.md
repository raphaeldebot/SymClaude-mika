# 0006 — Identité visuelle « Sylphéa » : jetons de design, page d'accueil, collections, filtres

- **Date :** 2026-12-08
- **Statut :** accepté (conception ; implémentation par `dev-symfony`, tests par `testeur`, contrôle par `verificateur`)
- **Remplace :** la décision « Design » du 2026-12-02 (néon cyberpunk / science-fiction spatiale), consignée dans `.claude/MEMORY.md`
- **S'appuie sur :** [ADR 0001](0001-modele-de-donnees.md) (modèle inchangé, aucun champ de caractéristiques), [ADR 0005](0005-back-office-easyadmin.md) (back-office au thème EasyAdmin standard, entrée AssetMapper `admin` séparée)

## Contexte

L'utilisateur demande une refonte visuelle complète (branche `feature/refonte-sylphea`) :

- **Marque :** « Les Flûtes Magiques » devient **« Sylphéa »** ; signature **« L'art du souffle »** ; accroche **« Chaque souffle raconte une histoire »**.
- **Direction :** boutique d'instruments haut de gamme, dark fantasy, artisanat, nature, élégance japonaise. Le néon spatial est abandonné : cyan et magenta, halos, glitch, champ d'étoiles (`starfield`), effet d'inclinaison (`tilt`), grille holographique, nébuleuse, lignes de balayage.
- **Palette imposée :** fond `#141813`, vert jade `#253D30`, or ancien `#C9A96E`, bois `#79523B`, ivoire `#EDE5D5`.
- **Polices :** Cormorant Garamond (titres) et Inter (interface), auto-hébergées (woff2 variables, sous-ensemble latin, licence OFL), sans CDN.

Décisions déjà prises par l'utilisateur :

1. `/` devient une vraie page d'accueil. C'est **la seule route modifiée** : son chemin et son nom (`app_accueil`) ne changent pas, seule la réponse passe d'une redirection à une page.
2. Ocarina et Pipeau sont présentées comme des **« collections »**. Le contrôleur du catalogue reçoit la liste des catégories depuis la base. Aucune catégorie n'est inventée.
3. L'instrument jouable et le son sont conservés et restylés. Le son reste **désactivé par défaut**.
4. Les images de démo restent des **illustrations GD**, régénérées dans la nouvelle palette (pas de vraies photos).
5. Aucune modification des entités, des migrations, de la sécurité (`security.yaml`, voters), des services métier, des routes (hors `/`), du workflow `order_process` ni du paiement.
6. Les classes et libellés sur lesquels s'appuient les tests sont conservés : `.pagination`, `.lignes-panier`, `.ligne-panier`, `.recap-panier`, `.compteur-panier .badge`, `.tableau-commandes`, `.flash-success` / `-error` / `-warning`, `#erreur-*`, `ul.grille li`, `.actions-paiement button`, `.discret`, `dl`, « Votre panier est vide », « Banque factice », « Rupture de stock », « Passer la commande », « En stock (N disponibles) », « Page X sur Y », `a[href="/admin"]`, etc.

Constats techniques (vérifiés dans le dépôt et dans le conteneur `php`) :

- Les styles sont importés par `assets/app.js` (`base.css`, `composants.css`, `animations.css`). AssetMapper réécrit les `url()` des polices vers des chemins versionnés, identiques à ceux que renvoie `asset()`.
- Le son est déjà coupé par défaut : `flute_synth.js` ne l'active que si `localStorage['flutes-son-actif'] === '1'`.
- `starfield_controller.js` fait tourner une boucle `requestAnimationFrame` sur un `<canvas>` permanent (`data-turbo-permanent`). `tilt_controller.js` écoute le pointeur sur chaque carte. Ces deux contrôleurs sont supprimés.
- Une règle CSS globale `form:not(.form-deconnexion)` habille **tous** les formulaires (largeur maximale, cadre, `clip-path`). Un nouveau formulaire (filtres) doit en être exclu explicitement.
- Le sélecteur de test `ul.grille li` compte **tous les `li` descendants** : une carte produit ne doit contenir **aucun** `li` imbriqué.
- Gabarits avec attribut `style` : `--i` sur les `li` (cascade d'apparition) et `aspect-ratio` sur `.sans-image` (fiche produit). Le favicon est un emoji en `data:` URI.
- LiipImagine 2.19 (lu dans `vendor/liip/imagine-bundle`) :
  - avec `webp.generate: true`, `CacheManager::getBrowserPath()` **renvoie toujours l'URL du contrôleur de résolution** (`!$this->webpGenerate && isStored(...)`). Chaque image passerait donc par PHP, puis par une redirection ;
  - avec `format: webp` dans un jeu de filtres, le contenu devient WebP mais **le chemin garde l'extension d'origine** (`.png`). Nginx servirait alors du WebP sous `Content-Type: image/png`, avec `nosniff`.
  - GD du conteneur : `WebP Support => true`.
- `IllustrationInstrumentGenerator` produit des PNG 900 × 900 nommés `md5('illustration-v2|'.$nom)`. Une baseline PHPStan limitée à cette classe existait alors.
- Les tests et la CI tournent sur MariaDB 11.4 : les fonctions de fenêtre (`ROW_NUMBER()`) sont disponibles.
- `security.yaml` redirige après connexion vers `app_catalogue`. Les tests `SecuriteControllerTest` l'attendent, et ce fichier n'est pas modifié.

## Décision

### 1. Marque

- `config/services.yaml` : `app.nom_boutique: 'Sylphéa'`. Le titre des pages, le pied de page, l'expéditeur et la signature des emails suivent automatiquement.
- Nouveau paramètre `app.signature_boutique: "L'art du souffle"`, exposé en global Twig `signature_boutique` (`config/packages/twig.yaml`). L'accroche « Chaque souffle raconte une histoire » n'apparaît que sur l'accueil : elle est écrite dans le gabarit.
- `DashboardController::configureDashboard()` : titre « Sylphéa — Administration ». Le thème EasyAdmin reste inchangé (ADR 0005).
- Texte de démonstration conservé dans le pied de page : « Sylphéa : boutique de démonstration, aucun achat réel. »

### 2. Jetons de design (`assets/styles/jetons.css`, nouveau, importé en premier)

#### 2.1 Couleurs sémantiques

| Jeton | Valeur | Rôle | Usage interdit |
| --- | --- | --- | --- |
| `--couleur-fond` | `#141813` | fond de page | — |
| `--couleur-surface` | `#1B211B` | cartes, formulaires, panneaux, en-tête | — |
| `--couleur-surface-2` | `#222C24` | surface surélevée (carte survolée, menu mobile, panneau instrument, `dl`) | — |
| `--couleur-jade` | `#253D30` | surface d'accent : héros, bandeau de collection, sélection de texte, ligne active | champs de formulaire posés dessus (bordure < 3:1) |
| `--couleur-bordure` | `#3A463C` | filets et séparations **décoratifs** | seul indicateur d'un contrôle |
| `--couleur-bordure-controle` | `#6E7A6C` | bord des champs, boutons secondaires, puces de filtre | sur jade |
| `--couleur-texte` | `#EDE5D5` (ivoire) | texte courant, titres | — |
| `--couleur-discret` | `#B3AB9B` | texte secondaire (`.discret`), aides, méta | — |
| `--couleur-or` | `#C9A96E` | accent : prix, liens, bouton principal, focus, badge panier | grands aplats décoratifs |
| `--couleur-or-clair` | `#DCC291` | survol des liens et du bouton principal | — |
| `--couleur-sur-or` | `#141813` | texte posé sur l'or (bouton principal, badge) | — |
| `--couleur-bois` | `#79523B` | décor seul : ornements, filets chauds, brume du fond | **tout texte** (2,64:1 sur le fond) |
| `--couleur-bois-clair` | `#B08463` | trait des ornements | texte |
| `--couleur-succes` | `#8FC4A0` | succès, « En stock » (jade éclairci) | — |
| `--couleur-alerte` | `#E8957F` | erreurs, « Rupture de stock » (terre cuite dérivée du bois) | — |
| `--couleur-avert` | `#E6A85C` | avertissements (ambre dérivé de l'or, plus saturé) | — |

Fonds des messages flash : `color-mix(in srgb, var(--couleur-surface) 88%, <couleur d'état>)`, soit `#29352B` (succès), `#342F27` (alerte), `#333123` (avertissement) et `#303125` (information, teinte or). Une bordure gauche de 3 px reprend la couleur d'état. Un **glyphe** (✓, ⚠, !, i) et le texte accompagnent toujours la couleur : l'information ne repose jamais sur la couleur seule.

Bouton désactivé : fond `#2A322B`, texte `--couleur-discret`.

#### 2.2 Contrastes WCAG 2.2 (calculés : luminance relative sRGB, (L1 + 0,05) / (L2 + 0,05))

Texte (seuil AA : 4,5:1 ; 3:1 pour un grand texte de 24 px, ou 18,66 px en gras) :

| Texte \ fond | fond `#141813` | surface `#1B211B` | surface-2 `#222C24` | jade `#253D30` |
| --- | --- | --- | --- | --- |
| ivoire `#EDE5D5` | **14,34** | **13,10** | **11,54** | **9,37** |
| discret `#B3AB9B` | **7,88** | **7,20** | **6,34** | **5,15** |
| or `#C9A96E` | **8,02** | **7,33** | **6,45** | **5,25** |
| or clair `#DCC291` | **10,40** | **9,51** | **8,37** | **6,80** |
| succès `#8FC4A0` | **9,04** | **8,26** | **7,27** | **5,91** |
| alerte `#E8957F` | **7,72** | **7,06** | **6,22** | **5,05** |
| avert `#E6A85C` | **8,65** | **7,91** | **6,96** | **5,66** |
| bois `#79523B` | 2,64 ✗ | 2,41 ✗ | 2,12 ✗ | 1,72 ✗ |

Paires spécifiques :

| Paire | Ratio | Verdict |
| --- | --- | --- |
| `--couleur-sur-or` sur or (bouton principal, badge panier) | 8,02 | AA (et AAA) |
| `--couleur-sur-or` sur or clair (bouton survolé) | 10,40 | AA |
| ivoire sur flash succès `#29352B` / succès sur ce fond | 10,24 / 6,45 | AA |
| ivoire sur flash alerte `#342F27` / alerte sur ce fond | 10,60 / 5,71 | AA |
| ivoire sur flash avertissement `#333123` / avert sur ce fond | 10,45 / 6,31 | AA |
| ivoire sur flash information `#303125` / or sur ce fond | 10,54 / 5,90 | AA |
| discret sur les fonds flash | ≥ 5,62 | AA |
| discret sur bouton désactivé `#2A322B` | 5,80 | AA (non exigé pour un contrôle inactif) |
| ivoire sur jade (sélection de texte) | 9,37 | AA |
| ivoire sur bois | 5,44 | autorisé, mais non utilisé (pas d'aplat bois porteur de texte) |
| ivoire / or clair / or sur le voile des cartes de collection (fond `#141813` à 90 % sur une image blanche, soit `#2B2F2B`, pire cas) | 10,9 / 7,9 / 6,1 | AA |

Éléments non textuels (seuil 3:1, critère 1.4.11) :

| Élément | Ratio | Verdict |
| --- | --- | --- |
| bordure-contrôle sur fond / surface / surface-2 | 3,99 / 3,64 / 3,21 | AA |
| bordure-contrôle sur jade | 2,61 | **interdit** : pas de champ sur jade |
| anneau de focus or sur fond / surface / jade | 8,02 / 7,33 / 5,25 | AA |
| anneau de focus d'un bouton or : décalage de 2 px, donc anneau or sur le fond | 8,02 | AA |
| bordure décorative `#3A463C` sur fond | 1,81 | décor seul, jamais seul indicateur |
| jade sur fond (bord du héros) | 1,53 | décor seul |

Règle : toute nouvelle paire texte/fond doit figurer dans ce tableau avec un ratio ≥ 4,5:1. Le test `ContrasteJetonsTest` (§ Tests) le vérifie pour les paires déclarées.

#### 2.3 Typographie

- **Cormorant Garamond** (variable, graisses 300 à 700) : titres `h1` à `h3`, mot-symbole « Sylphéa », grand prix de la fiche. **Jamais en dessous de 1,25 rem et jamais sous la graisse 500** : ses déliés disparaissent sur fond sombre.
- **Inter** (variable, graisses 100 à 900) : texte courant (400), libellés et navigation (500), boutons (600). Les chiffres utilisent `font-variant-numeric: tabular-nums` (prix, quantités, tableaux).
- Piles de secours : `"Cormorant Garamond", Garamond, "Times New Roman", serif` ; `Inter, system-ui, "Segoe UI", Roboto, sans-serif`.
- `font-synthesis: none` : aucun faux gras ni faux italique. **Aucun fichier italique** n'est livré ; la signature est composée en Inter capitales espacées.
- Échelle fluide (base de 16 px ; bornes vérifiées à 360 px et 1 280 px de large) :

| Jeton | Valeur | 360 px → 1 280 px | Usage |
| --- | --- | --- | --- |
| `--texte-xs` | `0.8125rem` | 13 px | surtitres en capitales (`letter-spacing: .14em`), mentions |
| `--texte-s` | `clamp(.875rem, .85rem + .1vw, .9375rem)` | 14 → 15 px | `.discret`, aides, fil d'Ariane |
| `--texte-m` | `clamp(1rem, .95rem + .2vw, 1.0625rem)` | 16 → 17 px | corps |
| `--texte-l` | `clamp(1.125rem, 1.05rem + .35vw, 1.3125rem)` | 18 → 21 px | introductions, prix des cartes |
| `--titre-4` | `clamp(1.25rem, 1.15rem + .45vw, 1.5rem)` | 20 → 24 px | `h3`, titres de cartes |
| `--titre-3` | `clamp(1.5rem, 1.3rem + 1.1vw, 2.125rem)` | 24 → 34 px | `h2` |
| `--titre-2` | `clamp(2rem, 1.6rem + 1.8vw, 3rem)` | 32 → 48 px | `h1` des pages |
| `--titre-1` | `clamp(2.5rem, 1.7rem + 3.6vw, 4.5rem)` | 40 → 72 px | `h1` du héros (accueil) |

Interlignes : corps 1,65, titres 1,15. La description de produit est limitée à 65 caractères par ligne (`max-width: 65ch`). La part en `rem` de chaque `clamp` respecte le zoom navigateur (critère 1.4.4).

#### 2.4 Espacements, rayons, ombres

- Espacements (base 4 px) : `--espace-1: .25rem`, `-2: .5rem`, `-3: .75rem`, `-4: 1rem`, `-5: 1.5rem`, `-6: 2rem`, `-7: 3rem`, `-8: 4rem`, `-9: 6rem`. Respiration verticale entre les sections : `--espace-section: clamp(3rem, 8vw, 6rem)`. Conteneur : `max-width: 72rem`, marges latérales `clamp(1rem, 4vw, 2rem)`. Le vide est un élément de composition (*ma*) : on préfère l'espace aux cadres.
- Rayons (sobres, japonisants) : `--rayon-petit: 2px` (champs, badges carrés), `--rayon-moyen: 4px` (boutons, cartes), `--rayon-grand: 8px` (panneaux, visuel de la fiche), `--rayon-pilule: 999px` (badge du panier, puces de collection). **Plus aucun `clip-path` à coins coupés.**
- Ombres (aucun halo coloré) :
  - `--ombre-1: 0 1px 2px rgb(0 0 0 / .4)` ;
  - `--ombre-2: 0 8px 20px -8px rgb(0 0 0 / .6)` ;
  - `--ombre-3: 0 18px 40px -14px rgb(0 0 0 / .7), 0 0 0 1px rgb(201 169 110 / .18)` (carte survolée : ombre plus un liseré or très discret).
  - Seule lueur autorisée : `--lueur-or: 0 0 0 3px rgb(201 169 110 / .35)`, réservée au trou actif de l'instrument et à l'onde `.joue`.

#### 2.5 Mouvement

- Jetons : `--duree-rapide: 150ms` (couleurs, bordures), `--duree-moyenne: 300ms` (élévation des cartes, menu, flash), `--duree-lente: 600ms` (entrée du héros, zoom d'image) ; `--courbe-douce: cubic-bezier(.22, .61, .36, 1)` (sorties), `--courbe-symetrique: cubic-bezier(.65, 0, .35, 1)`.
- Seules `opacity` et `transform` sont animées ; jamais `filter`, `backdrop-filter`, `box-shadow` en boucle ni `letter-spacing`.
- Inventaire autorisé :

| Élément | Animation |
| --- | --- |
| Carte | `translateY(-2px)` et `--ombre-3` au survol ou au focus ; image `scale(1.03)` en `--duree-lente` |
| Héros | surtitre puis `h1` puis actions : `opacity` + `translateY(8px)`, une fois, décalés de 80 ms |
| Flash | `opacity` + `translateY(-4px)`, une fois |
| Badge du panier | `scale(1.15)` puis retour, une fois, au changement de valeur (`pop_controller` conservé) |
| Menu mobile | `opacity` + `translateY(-8px)`, `--duree-moyenne` |
| Trou de l'instrument | `scale(.96)` à l'appui ; `--lueur-or` tant que la note est tenue |
| Note flottante | conservée, de couleur or |
| `.joue` (son en cours) | un anneau or à 30 % qui s'élargit, tant que le son joue (action de l'utilisateur, son activé) |
| Indicateur de chargement (`.bouton.chargement`) | rotation, seule animation infinie fonctionnelle |

- **Interdits :** animations décoratives infinies, clignotement (risque photosensible), parallaxe, inclinaison 3D, glitch, balayage, dégradé conique tournant, révélation au défilement.
- `prefers-reduced-motion: reduce` : le « coupe-circuit » global actuel est conservé (durées à 0,001 ms, une seule itération). En plus : aucune `transform` au survol, entrée du héros sans mouvement, onde `.joue` remplacée par un liseré or fixe, note flottante omise (déjà le cas dans `instrument_controller.js`), `scroll-behavior: auto`.

### 3. Ornements SVG autorisés

Tous sont **originaux**, dessinés dans le dépôt, en traits simples, monochromes (`stroke="currentColor"`, couleur fixée en CSS : or, bois clair ou bordure), avec `aria-hidden="true"` et `focusable="false"`. Chacun pèse moins de 2 Ko, sans filtre, sans dégradé et sans texte. Ils sont **inclus en ligne** par des partiels Twig `templates/_ornements/*.svg.twig`.

| Partiel | Motif | Emplacements |
| --- | --- | --- |
| `filet.svg.twig` | filet horizontal fin, avec en son centre une feuille de ginkgo stylisée entre deux points | séparateur de sections (accueil, fiche, pied de page) |
| `coins.svg.twig` | quatre équerres fines à volute, aux angles | cadre du visuel de la fiche, cadre du héros |
| `volute.svg.twig` | lignes de souffle ondulées (vent stylisé) | sous les titres `h2` de l'accueil, bandeau de collection |
| `branche.svg.twig` | silhouette de branche de pin aux aiguilles en traits | héros (côté droit, `--couleur-bois-clair`, opacité ≤ .6, jamais sous le texte) |
| `lune.svg.twig` | ensō : cercle au pinceau, ouvert en haut à droite | héros (derrière la branche), monogramme |

Règles :

- trois ornements au plus par écran ;
- aucun ornement sous un texte avec une opacité supérieure à .25 ;
- les ornements sont masqués (`display: none`) en `forced-colors: active` et sous 360 px de large lorsqu'ils gênent ;
- **interdits** : caractères japonais ou chinois (risque de contresens), runes ou glyphes copiés d'une œuvre, symboles religieux, crânes, motifs reconnaissables d'une licence (jeu, film, studio), `data:` URI dans le CSS.

### 4. Logo et favicon

- **Monogramme** (`templates/_partiels/logo.html.twig`, SVG en ligne, `viewBox="0 0 64 64"`, traits arrondis, aucun texte) :
  - un ensō or (trait d'épaisseur 5 sur 64, ouvert en haut à droite) ;
  - à l'intérieur, une flûte droite ivoire inclinée de 20°, rectangle arrondi fin percé de trois trous couleur fond ;
  - de son bec part une volute de souffle or, en forme de « S » couché (initiale de Sylphéa), qui sort du cercle par son ouverture.

  Le monogramme est affiché à 32 px dans l'en-tête et à 48 px dans le pied de page.
- **Mot-symbole** en HTML (pas en SVG, pour l'accessibilité, la police web et une future traduction de la signature) : « Sylphéa » en Cormorant Garamond 600, `letter-spacing: .06em`, ivoire. Dessous, la signature `{{ signature_boutique }}` en Inter 500, `--texte-xs`, capitales, `letter-spacing: .22em`, couleur or ; elle n'est affichée qu'à partir de 48 rem de large. Le lien porte le nom accessible « Sylphéa » suivi de « — accueil » en `.sr-only`.
- **Favicon** : `public/favicon.svg`, servi directement par Nginx (`try_files $uri`), déclaré par `<link rel="icon" href="/favicon.svg" type="image/svg+xml">`. C'est une version simplifiée du monogramme pour 16 px (ensō et flûte à deux trous, sans volute), sur un carré `#141813` à rayon 12 sur 64, sans police, sans `<script>`, sans référence externe. Il remplace l'emoji en `data:` URI. S'y ajoute `<meta name="theme-color" content="#141813">`.

### 5. Structure des pages

Gabarit commun (`base.html.twig`) :

- lien d'évitement « Aller au contenu » (`.lien-evitement`, visible au focus) vers `<main id="contenu" tabindex="-1">` ;
- en-tête `position: sticky`, fond `--couleur-fond` à 96 % **sans `backdrop-filter`**, filet bas `--couleur-bordure` ;
- `{% block meta_description %}` dans `<head>` ;
- plus de `.fond` permanent : le fond est un `body::before` fixe et statique, fait de deux dégradés radiaux (brume jade en haut à gauche, voile bois très léger en haut à droite) ;
- **un seul `h1` par page** (le logo n'est pas un titre).

#### 5.1 Page d'accueil (`/`, `app_accueil`, `templates/accueil/index.html.twig`)

1. **Héros** (`section.heros`, fond dégradé jade vers fond, ornements `lune`, `branche` et `coins`) : surtitre « L'art du souffle », `h1` « Chaque souffle raconte une histoire » (`--titre-1`), introduction de deux lignes au plus. L'introduction ne cite **aucune catégorie en dur** (les collections sont extensibles) : par exemple « Des flûtes choisies pour les passionnés de musique et les collectionneurs. » Deux actions : bouton « Découvrir les collections » (`#collections`) et lien « Voir tout le catalogue ». Mise en page asymétrique sur grand écran (texte sur 7 colonnes, visuel sur 5) ; le visuel passe sous le texte sur mobile. **Aucune image matricielle** : l'élément LCP est le titre.
2. **Collections** (`section#collections`, `h2` « Les collections », ornement `volute`) : une carte par catégorie ayant au moins un produit actif, triée par nom. Chaque carte porte la miniature du produit actif le plus récent de la collection, avec `alt=""` puisque le nom figure dans le lien. On y trouve aussi le `h3` du nom, la description limitée à 3 lignes (`line-clamp`), le compte « 12 pièces » (accord au singulier) et le lien « Explorer la collection » vers `app_catalogue_categorie`. La section est absente s'il n'y a aucune collection.
3. **Nouveautés** (`h2` « Nouveautés ») : les 4 produits actifs les plus récents, via le partiel de carte (titre en `h3`), dans `ul.grille.grille-nouveautes`, puis le lien « Voir tout le catalogue ».
4. **L'art du souffle** (`h2`, ornement `filet`) : trois engagements en `h3` avec un court texte : « Choisies une à une », « Bois, terre et céramique », « Écoutez avant de choisir » (renvoie à l'instrument jouable, fonctionnalité réelle). **Ces textes sont fictifs : à faire valider par l'utilisateur.**

Données : `CatalogueController::accueil()` rend `accueil/index.html.twig` avec `collections` (`CategoryRepository::listerCollections()`) et `nouveautes` (`ProductRepository::derniersActifs(4)`). Aucune logique dans le contrôleur.

#### 5.2 Catalogue et collections (`/catalogue`, `/catalogue/categorie/{slug}`)

- `/catalogue` : `h1` « Catalogue », court chapeau, puis **barre des collections** `nav.categories` (`aria-label="Collections"`, liens-puces « Toutes les pièces », puis une puce par collection issue de `listerCollections()`, `aria-current="page"` sur la puce active). Viennent ensuite la barre de filtres (§ 6), la grille et la pagination.
- `/catalogue/categorie/{slug}` (page de collection) : **bandeau de collection** sur fond jade (surtitre « Collection », `h1` = nom de la catégorie, description, compte « N pièces » tiré du `count()` du `Paginator`, ornement `volute`), puis la même barre des collections, les filtres, la grille et la pagination. Une catégorie sans produit actif reste accessible par son URL (route inchangée) et affiche « Aucun produit à afficher pour le moment. » ; elle n'apparaît simplement pas dans la barre.
- **Carte produit** (partiel `templates/catalogue/_carte_produit.html.twig`, paramètres `produit`, `niveau_titre` = 2 ou 3, `prioritaire` = booléen) :
  - un seul lien englobant l'image (`alt=""`), le surtitre de la collection, le titre, le prix, et la mention `.rupture` « Rupture de stock » si le stock est à 0 ;
  - puis `<twig:AddToCartButton ... :compact="true" />` ;
  - `data-controller="son"` conservé, `tilt` retiré ;
  - **aucun `li` ni `ul` dans la carte** (sélecteur de test `ul.grille li`).
- Grille : 1 colonne sous 30 rem, 2 jusqu'à 48 rem, 3 au-delà (9 produits par page, inchangé). Cascade d'apparition supprimée, donc plus d'attribut `style="--i"`.

#### 5.3 Fiche produit (`/produit/{id}`)

- Fil d'Ariane `nav.fil-ariane` (`aria-label="Fil d'Ariane"`) en `<ol>` : Accueil › Catalogue › {collection}, dernier élément en `aria-current="page"`.
- Grille de 12 colonnes à partir de 64 rem :
  - **visuel** sur 7 colonnes : image `product_large`, `fetchpriority="high"`, sans `loading="lazy"`, `width`/`height` 800, encadrée par l'ornement `coins` ; dessous, le panneau « Essayez l'instrument » ;
  - **informations** sur 5 colonnes, `position: sticky` sous l'en-tête : surtitre « Collection {nom} » (lien), `h1` du nom (Cormorant, `--titre-2`), prix (Cormorant 600, or), disponibilité (`.disponible` « En stock (N disponibles) » ou `.rupture` « Rupture de stock », textes inchangés), bouton d'ajout, `filet`, `h2` « Description », texte (65 caractères par ligne), puis une liste de réassurance factuelle : « Livraison offerte en Belgique », « Paiement de démonstration : aucun débit réel ».
- Sous 64 rem, une seule colonne dans l'ordre : visuel, informations, instrument (ordre visuel = ordre DOM).
- `.sans-image` : `aspect-ratio: 1` passe dans le CSS (l'attribut `style` est retiré) ; fond surface-2 avec le monogramme en filigrane.
- **Instrument restylé** (classes conservées : `.instrument`, `.trou`, `.active`, `.instrument-appel`, `.note-flottante`, `.joue`) :
  - panneau surface-2, rayon grand ;
  - trous : disques sombres (`radial-gradient` de bois foncé vers fond) bordés de `--couleur-bordure-controle` ; note en Inter 600 ivoire ; touche `kbd` discrète ;
  - `.active` : bordure or et `--lueur-or`, sans pulsation infinie ;
  - appel « Activez le son pour jouer » en flash d'information (or) ;
  - son toujours coupé par défaut, aucun changement de `flute_synth.js` ni de sa clé de stockage.

#### 5.4 Autres pages

Panier, commande, compte, connexion, inscription et banque factice : **restylage par le CSS seul**. Les seules retouches de gabarit autorisées sont le retrait des `style="--i: …"` des `li.ligne-panier` et l'éventuel ajout de classes d'enveloppe. Classes, identifiants et libellés testés sont inchangés. La page « Banque factice » garde un bandeau d'avertissement `.flash-warning` bien visible. L'email de confirmation n'est pas restylé (point ouvert).

#### 5.5 Menu mobile (moins de 48 rem)

- L'en-tête montre le logo (sans signature), le **compteur du panier toujours visible** (sorti de la zone repliable) et un bouton « Menu » : `button.bouton-menu`, `aria-expanded`, `aria-controls="navigation-principale"`, icône SVG trois traits / croix et libellé visible « Menu ».
- Le panneau `#navigation-principale` se déplie **sous l'en-tête**, en pleine largeur : il ne recouvre pas la page et n'est **pas une modale**, donc pas de piège à focus. Il empile Catalogue, Mon compte (ou Connexion, Inscription), Administration, Déconnexion et le bouton son, avec des cibles d'au moins 44 × 44 px.
- `assets/controllers/menu_controller.js` (Stimulus, ~40 lignes) :
  - `connect()` pose `data-menu-pret` sur l'en-tête et replie le menu ;
  - basculement au clic ; `Escape` ferme et rend le focus au bouton ; un clic hors du panneau ferme ;
  - fermeture sur `turbo:before-cache` (pas d'état ouvert dans le cache Turbo) ;
  - à partir de 48 rem, le menu est toujours visible (CSS) et le bouton est masqué.
- **Amélioration progressive :** sans JavaScript, aucun attribut `data-menu-pret`, donc la navigation est affichée dépliée (retour à la ligne, comme aujourd'hui). Le serveur ne rend jamais `hidden` sur la navigation.
- Bouton son : les emojis 🔇 / 🔊 sont remplacés par deux icônes SVG en ligne. Le CSS affiche l'une ou l'autre selon `[aria-pressed]`. `son-interrupteur_controller.js` n'écrit plus `textContent` ; il continue de gérer `aria-pressed`, `aria-label` et `title`.

### 6. Filtres et tri du catalogue

Ce qui est possible **sans toucher au modèle** :

| Critère | Colonne | Code nécessaire | Retenu |
| --- | --- | --- | --- |
| Collection | `product.category_id` (route existante) | contrôleur : passer `collections` au gabarit ; repository : `CategoryRepository::listerCollections()` | **oui** (phase 3) |
| Tri « Nouveautés » (par défaut) | `created_at DESC, id DESC` | existant | **oui** |
| Tri « Prix croissant » / « Prix décroissant » | `price_in_cents` | enum `App\Enum\TriCatalogue`, propriété `tri` de `CatalogueQuery`, paramètre de `ProductRepository::paginerActifs()` | **oui** (phase 4, à confirmer) |
| Tri « Nom (A → Z) » | `name` (collation utf8mb4) | idem | **oui** (phase 4) |
| « En stock seulement » | `stock > 0` | `CatalogueQuery::enStock` (bool), `andWhere('p.stock > 0')` | **oui** (phase 4) |
| Fourchette de prix | `price_in_cents` | deux entiers dans le DTO (euros convertis en centimes, jamais de `float`) | non (interface lourde pour 18 produits) |
| Tonalité, matériau, nombre de trous, registre | — | **impossible sans modèle** (ADR 0001 : ces informations ne sont que dans le nom et la description) | non |
| Recherche texte | `name`, `description` | `LIKE` sans index | non (hors périmètre) |

Mise en œuvre (phase 4) :

- `App\Enum\TriCatalogue: string` : `Nouveautes = 'nouveautes'`, `PrixCroissant = 'prix-croissant'`, `PrixDecroissant = 'prix-decroissant'`, `Nom = 'nom'`, avec `libelle(): string`.
- `CatalogueQuery` : `public TriCatalogue $tri = TriCatalogue::Nouveautes` et `public bool $enStock = false`. Une valeur inconnue de `tri` fait échouer `#[MapQueryString]` (404, comme une page invalide). Vérifier par un test que `enStock=1` est bien converti en `true`.
- `ProductRepository::paginerActifs(int $page, int $parPage, ?Category $categorie = null, TriCatalogue $tri = TriCatalogue::Nouveautes, bool $enStockSeulement = false)` : `ORDER BY` choisi par `match` sur l'enum (**liste blanche**, aucune chaîne utilisateur dans le DQL), avec `p.id DESC` en départage final pour une pagination stable. Aucun index ajouté (18 produits) : un index `(is_active, price_in_cents)` se discuterait, avec migration, si le catalogue grossissait.
- Gabarit `catalogue/_filtres.html.twig` :
  - `<form class="filtres" method="get">` (sans action, donc l'URL courante ; pas de CSRF pour un `GET` sans effet) ;
  - `<label>Trier par <select name="tri">` et `<label><input type="checkbox" name="enStock" value="1"> En stock seulement</label>` ;
  - bouton `bouton-secondaire` « Appliquer » ; **pas d'envoi automatique au changement** (critère 3.2.2) ;
  - le paramètre `page` est omis, donc retour à la page 1.
- CSS : la règle globale devient `form:not(.form-deconnexion, .filtres)`. Le formulaire `.filtres` est en ligne (flex) et **ne contient aucun `ul`** (la règle `form ul li` habille les erreurs Symfony).
- Pagination : les liens conservent `tri` et `enStock` quand ils diffèrent des valeurs par défaut. Le contrôleur passe `requete` au gabarit ; le texte « Page X sur Y » est inchangé.

### 7. Accessibilité

- WCAG 2.2 AA visé.
- `lang="fr"`, un seul `h1`, hiérarchie de titres sans saut, lien d'évitement, régions `header` / `nav` (étiquetées) / `main` / `footer`.
- Focus : `outline: 2px solid var(--couleur-or); outline-offset: 2px`, jamais retiré. Plus de `clip-path` qui couperait l'anneau.
- Cibles tactiles : au moins 44 × 44 px pour la navigation mobile, les boutons ronds du panier et les trous de l'instrument (minimum légal 24 × 24, critère 2.5.8).
- Information jamais portée par la couleur seule (glyphes des flashs, `.rupture` ✕, `.disponible` ●, erreurs ⚠).
- Images de cartes en `alt=""` (le nom est dans le lien) ; image de la fiche en `alt="{{ produit.name }}"` ; SVG décoratifs en `aria-hidden`.
- `prefers-reduced-motion` (§ 2.5). `forced-colors: active` : ornements masqués, focus en `Highlight`, bordures en `CanvasText`. `prefers-contrast: more` : `--couleur-bordure` prend la valeur de `--couleur-bordure-controle` et `--couleur-discret` celle de `--couleur-texte`.
- Mise en page sans défilement horizontal à 320 px et sans perte d'information au zoom à 200 % (critère 1.4.10).
- Son : coupé par défaut, activation explicite, état annoncé par `aria-pressed` et `aria-label`.

### 8. Performance

- **Polices :** deux fichiers seulement, `inter-latin-wght-normal.woff2` et `cormorant-garamond-latin-wght-normal.woff2` (Fontsource, `@fontsource-variable/inter` et `@fontsource-variable/cormorant-garamond`, dossier `files/`). Ils sont téléchargés **une fois** par le développeur et versionnés dans `assets/fonts/` (aucune requête externe à l'exécution). Les deux sont préchargés dans `<head>`, **avant** `importmap()` :
  ```twig
  <link rel="preload" href="{{ asset('fonts/inter-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
  ```
  Même chose pour Cormorant. L'attribut `crossorigin` est obligatoire, même en même origine, et l'URL doit être **identique** à celle réécrite par AssetMapper dans le CSS (sinon double téléchargement). `font-display: swap`. Faces de secours à métriques ajustées (`size-adjust`, `ascent-override`) facultatives, à calibrer si un décalage de mise en page est visible.
- **JavaScript :** retrait de `starfield` (boucle `requestAnimationFrame` permanente) et de `tilt` ; ajout de `menu_controller.js` seulement.
- **CSS :** retrait de `backdrop-filter`, des `filter: drop-shadow` animés et des dégradés coniques animés. Cinq feuilles (`jetons`, `base`, `composants`, `pages`, `animations`), environ 40 Ko non minifiés au plus (AssetMapper sert chaque fichier par PHP en dev : ne pas multiplier les fichiers).
- **Images (WebP : décision) :** `IllustrationInstrumentGenerator` écrit **directement des sources WebP** (`imagewebp(..., 82)`, extension `.webp`). Les dérivés Liip gardent le format source et l'extension `.webp`, et Nginx les sert avec le bon type MIME. Les images envoyées dans le back-office gardent leur format (JPEG, PNG ou WebP acceptés). Rejeté : `liip_imagine.webp.generate` (tout passe par le contrôleur PHP, vérifié dans `CacheManager::getBrowserPath()`) et `format: webp` par jeu de filtres (extension `.png` conservée, type MIME faux avec `nosniff`).
- **Tailles :** nouveau jeu `product_medium` (600 × 600, `outbound`, `quality: 80`). Les cartes utilisent `srcset="… 300w, … 600w"` (`product_thumb`, `product_medium`) avec `sizes="(min-width: 64rem) 22rem, (min-width: 30rem) 45vw, 92vw"`, ainsi que `width`/`height` sur toute image (pas de décalage de mise en page). `loading="lazy"` et `decoding="async"` partout, **sauf** les 3 premières cartes du catalogue (`prioritaire`) et l'image de la fiche. Les noms `product_thumb` et `product_large` sont inchangés ; tout gabarit passe par le filtre `miniature_produit`.
- **Budget indicatif** (premier chargement de l'accueil, hors cache) : polices ~110 Ko ; CSS ~40 Ko ; images ~6 × 25 Ko. À mesurer dans l'onglet Réseau, sans en faire un test automatisé.

### 9. Impact sur la CSP

**Aucun.** Polices, CSS, SVG, favicon et images restent en même origine ; les ornements et le monogramme sont des SVG en ligne dans le HTML. Aucun `<script>` ni `<style>` en ligne n'est ajouté, aucun CDN. `docker/nginx/default.conf` et `prod.conf` sont inchangés. La refonte **prépare** la CSP complète (point ouvert M1) : retrait du favicon en `data:` URI (compatible avec un futur `img-src 'self'`), retrait de tous les attributs `style` des gabarits de la boutique (compatible avec un `style-src` sans `'unsafe-inline'`), `font-src 'self'` suffisant. Restera à traiter avec M1, hors de cette ADR : la barre de progression de Turbo injecte un `<style>` (nonce via `<meta name="csp-nonce">`).

### 10. Invariants préservés

Aucune entité, migration, route (hors réponse de `/`), configuration de sécurité, voter, workflow, passerelle de paiement ni service métier n'est modifié. Les seuls ajouts côté PHP sont deux **méthodes de lecture** de repository, un DTO de lecture, une enum de tri et des champs du DTO de requête. Montants : le gabarit affiche toujours `priceInCents|prix`, aucun `float`. Snapshot `OrderItem` intact. `workflow:dump order_process` inchangé. `security.yaml` inchangé : la connexion redirige toujours vers `/catalogue`.

## Fichiers

| Fichier | Statut | Phase |
| --- | --- | --- |
| `assets/fonts/inter-latin-wght-normal.woff2`, `assets/fonts/cormorant-garamond-latin-wght-normal.woff2` | créés | 1 |
| `assets/fonts/LICENSE-inter.txt`, `assets/fonts/LICENSE-cormorant-garamond.txt` (OFL 1.1, copyright exact repris des paquets) | créés | 1 |
| `assets/fonts/LICENCES.md` | modifié | 1 |
| `assets/fonts/orbitron-latin-wght-normal.woff2`, `exo-2-latin-wght-normal.woff2`, `LICENSE-orbitron.txt`, `LICENSE-exo-2.txt` | supprimés | 1 |
| `assets/styles/jetons.css` | créé | 1 |
| `assets/styles/base.css`, `assets/styles/animations.css` | réécrits | 1 |
| `assets/styles/composants.css` | réécrit | 2 |
| `assets/styles/pages.css` (accueil, bandeau de collection, fiche) | créé | 3 |
| `assets/app.js` (imports : jetons, base, composants, pages, animations) | modifié | 1 |
| `assets/controllers/starfield_controller.js`, `assets/controllers/tilt_controller.js` | supprimés | 1 |
| `assets/controllers/menu_controller.js` | créé | 2 |
| `assets/controllers/son-interrupteur_controller.js` (icônes SVG, plus d'emoji) | modifié | 2 |
| `public/favicon.svg` | créé | 1 |
| `templates/base.html.twig` (préchargements, favicon, logo, lien d'évitement, menu, suppression de `.fond`, pied de page) | modifié | 1 et 2 |
| `templates/_partiels/logo.html.twig`, `templates/_ornements/{filet,coins,volute,branche,lune}.svg.twig` | créés | 1 et 3 |
| `templates/catalogue/_carte_produit.html.twig` | créé | 2 |
| `templates/catalogue/liste.html.twig` (partiel de carte, barre des collections, bandeau, sans `tilt` ni `style`) | modifié | 2 et 3 |
| `templates/catalogue/detail.html.twig`, `templates/catalogue/_instrument.html.twig` | modifiés | 3 |
| `templates/catalogue/_filtres.html.twig` | créé | 4 |
| `templates/accueil/index.html.twig` | créé | 3 |
| `templates/components/CartLive.html.twig`, `templates/commande/index.html.twig`, `templates/compte/commande.html.twig` (retrait de `style="--i"`) | modifiés | 2 |
| `config/services.yaml` (`app.nom_boutique`, `app.signature_boutique`), `config/packages/twig.yaml` (global `signature_boutique`) | modifiés | 1 |
| `config/packages/liip_imagine.yaml` (`product_medium`) | modifié | 5 |
| `src/Controller/CatalogueController.php` (`accueil()` rend la page ; collections et requête passées à la liste) | modifié | 3 et 4 |
| `src/Controller/Admin/DashboardController.php` (titre) | modifié | 1 |
| `src/Dto/ApercuCollection.php` (`final readonly` : `Category $categorie`, `int $nombreProduits`, `?string $image`) | créé | 3 |
| `src/Repository/CategoryRepository.php` (`listerCollections()`) | modifié | 3 |
| `src/Repository/ProductRepository.php` (`derniersActifs()`, puis tri et stock dans `paginerActifs()`) | modifié | 3 et 4 |
| `src/Enum/TriCatalogue.php` | créé | 4 |
| `src/Dto/CatalogueQuery.php` (`tri`, `enStock`) | modifié | 4 |
| `src/Factory/IllustrationInstrumentGenerator.php` (palette, motifs, WebP, version `v3`) | modifié | 5 |
| `phpstan-baseline.neon` | supprimé (aucune baseline ; `composer phpstan` doit passer sans elle, à vérifier par `verificateur`) | 5 |
| tests (voir ci-dessous) | créés ou modifiés | 3 à 6 |
| `README.md`, `docs/architecture/overview.md` (nom, design, accueil) | modifiés | 6 (`redacteur-docs`) |
| `CLAUDE.md` § 1 (nom de la boutique) | modifié | session principale |

Détail des requêtes de lecture (phase 3) :

- `CategoryRepository::listerCollections(): list<ApercuCollection>` fait deux requêtes :
  1. DQL `SELECT c, COUNT(p.id) AS nombre FROM Category c JOIN c.products p WITH p.active = true GROUP BY c.id ORDER BY c.name ASC` ;
  2. DBAL `SELECT category_id, image_filename FROM (SELECT category_id, image_filename, ROW_NUMBER() OVER (PARTITION BY category_id ORDER BY created_at DESC, id DESC) AS rang FROM product WHERE is_active = 1 AND image_filename IS NOT NULL) t WHERE rang = 1` (MariaDB 11.4, tests et CI compris).

  L'image est un nom de fichier, passé au filtre `miniature_produit` qui accepte un nom nu. Pas de requête par catégorie.
- `ProductRepository::derniersActifs(int $nombre): list<Product>` réutilise `creerQueryBuilderActifs()` avec `addSelect('c')`, `createdAt DESC`, `id DESC` et `setMaxResults`.

### Illustrations GD (phase 5)

- **Révision (version `v4`, 2026-12-08)** : rendu sobre de type « packshot », sans aucun décor. **Supprimés** : lune, ensō, cercles, anneaux, branche de pin, brume, liserés et gravures d'accent. **Conservés** : fond vert profond (#141813 vers jade #253D30) avec lumière large en haut à gauche et vignettage doux. **Ajoutés** : éclairage de studio (volume par paliers décalés vers la lumière, lumière réfléchie sur le bord opposé, reflets spéculaires doux dont l'intensité dépend de la matière), ombre portée floue et ombre de contact (flou gaussien en basse résolution), veinage fin, cernes et pores du bois, mouchetures de la céramique, grain fin. Aucun ornement ni élément décoratif d'arrière-plan n'est autorisé dans les illustrations de produits. GD ne produit pas de vraie photo : le rendu reste une illustration très soignée.
- Historique (versions `v2` et `v3`) : dégradé radial fond vers jade, brume, lune ou ensō, aiguilles de pin en traits fins.
- Supprimés : grille holographique, champ d'étoiles, circuits, runes lumineuses.
- Matières reconnues dans le nom : conservées, ce sont elles qui colorent le corps de l'instrument.
- Rendu déterministe conservé (graine `crc32($nom)`).
- Nom de fichier `md5('illustration-v4|'.$nom)` + `.webp` (`v3` avant la révision) : le changement de nom évite que Liip serve d'anciennes miniatures en cache.
- Après déploiement local : `php bin/console liip:imagine:cache:remove` puis `doctrine:fixtures:load -n`. Les anciens fichiers de `public/uploads/products/` (ignoré par git) peuvent être supprimés à la main.

## Découpage pour `dev-symfony`

Chaque phase se termine par `lint:twig`, `lint:yaml`, `lint:container`, `composer phpstan`, les tests concernés, puis la suite complète en fin de chantier (`verificateur`).

1. **Fondations** : polices et licences, `jetons.css`, réécriture de `base.css` et `animations.css`, `app.js`, `base.html.twig` (préchargements, favicon, `theme-color`, logo et mot-symbole, lien d'évitement, fond statique, pied de page), suppression de `starfield` et `tilt` (et de `data-controller="tilt"` dans `liste.html.twig`), nom et signature de la boutique, titre du tableau de bord. Vérification : suite verte (aucun test ne dépend du nom).
2. **Composants** : réécriture de `composants.css` (flashs, boutons, cartes, formulaires et règle globale, panier, tableau, pagination, badge, `dl`, `.sans-image`, instrument restylé), partiel `_carte_produit`, retrait des `style="--i"`, menu mobile (`menu_controller.js` et CSS), icônes du bouton son.
3. **Accueil, collections, fiche** : DTO `ApercuCollection`, `listerCollections()`, `derniersActifs()`, `accueil()`, gabarit d'accueil, barre des collections et bandeau de collection, ornements, restructuration de la fiche, `pages.css`. Mise à jour de `CatalogueControllerTest::testAccueilRedirigeVersLeCatalogue` (remplacé, voir les tests).
4. **Tri et « en stock »** (*facultatif, à confirmer par l'utilisateur*) : `TriCatalogue`, `CatalogueQuery`, `paginerActifs()`, `_filtres.html.twig`, paramètres conservés par la pagination.
5. **Illustrations et images** : générateur WebP dans la palette, jeu `product_medium`, `srcset`/`sizes`, purge du cache Liip et rechargement des fixtures, suppression de la baseline PHPStan.
6. **Garde-fous et documentation** : tests d'architecture et de contraste (`testeur`), `redacteur-docs` (README, `overview.md`). Facultatif, `devops` : `location = /favicon.ico { log_not_found off; access_log off; return 204; }` dans les deux configurations Nginx, pour que la requête implicite du navigateur ne passe plus par Symfony.

Enchaînement : `dev-symfony` (phases 1 à 5) → `testeur` → `verificateur` → `redacteur-docs`. Ni `migrations` (aucun changement de schéma) ni `auditeur-securite` (aucune surface nouvelle : un formulaire `GET` sans effet, validé par le DTO).

## Tests attendus (`testeur`)

- **Accueil** (`tests/Controller/AccueilControllerTest.php`, qui remplace `testAccueilRedirigeVersLeCatalogue`) :
  - `GET /` → 200, sans redirection ; un seul `h1`, qui contient « Chaque souffle raconte une histoire » ; « L'art du souffle » présent ; titre de page contenant « Sylphéa » ;
  - une carte et un lien `/catalogue/categorie/{slug}` par catégorie ayant un produit actif ; catégorie sans produit actif (ou avec seulement des produits inactifs) absente ; compte « N pièces » exact (produits inactifs exclus) ;
  - au plus 4 nouveautés, du plus récent au plus ancien, sans produit inactif.
- **Catalogue** (`CatalogueControllerTest`, tests existants inchangés et verts) : barre des collections présente (lien par catégorie non vide, `aria-current="page"` sur la collection courante) ; `ul.grille li` compte toujours 9 puis 1 ; la page d'une catégorie vide répond 200 avec « Aucun produit à afficher » ; `h1` de la fiche = nom du produit.
- **Tri et filtre** (phase 4) : `?tri=prix-croissant`, `prix-decroissant` et `nom` donnent l'ordre attendu (lecture des titres de cartes) ; `?tri=inconnu` → 404 ; `?enStock=1` masque les produits à stock 0 ; les liens de pagination conservent `tri` et `enStock` ; « Page 1 sur 2 » inchangé.
- **Repositories** (`tests/Repository/CategoryRepositoryTest.php`, `ProductRepositoryTest.php`) : `listerCollections()` (tri par nom, compte des seuls actifs, image du produit actif le plus récent ayant une image, `null` sans image) ; `derniersActifs()` (limite, ordre, inactifs exclus).
- **Gabarit commun** : lien `a[href="#contenu"]` et `main#contenu` ; `button.bouton-menu[aria-controls="navigation-principale"][aria-expanded="false"]` ; `#navigation-principale` rendu sans attribut `hidden` ; `.compteur-panier .badge` toujours trouvé ; `link[rel="icon"][href="/favicon.svg"]` ; deux `link[rel="preload"][as="font"][crossorigin]`.
- **Garde-fous** (`tests/Architecture/IdentiteVisuelleGardeFousTest.php`) :
  - aucune URL `http://` ou `https://` dans `assets/styles/*.css` ;
  - aucun `fonts.googleapis`, `fonts.gstatic` ni CDN dans `templates/` et `assets/` (hors `assets/vendor/`) ;
  - aucun attribut `style="` dans `templates/` hors `emails/`, `admin/` et `bundles/` ;
  - aucun `data:` dans les CSS ;
  - plus de trace de `Orbitron`, `Exo 2`, `--cyan`, `--magenta`, `starfield`, `tilt` dans `assets/` et `templates/` ;
  - les fichiers de police préchargés existent dans `assets/fonts/`.
- **Contrastes** (`tests/Design/ContrasteJetonsTest.php`, unitaire) : lit les valeurs hexadécimales de `assets/styles/jetons.css` et vérifie les ratios des paires déclarées en § 2.2 (≥ 4,5 pour le texte, ≥ 3 pour `--couleur-bordure-controle` et le focus).
- **Illustrations** (`IllustrationInstrumentGeneratorTest`, modifié) : `IMAGETYPE_WEBP`, 900 × 900, extension `.webp`, rendu déterministe, deux noms donnant deux images différentes.

## Alternatives écartées

| Alternative | Raison du rejet |
| --- | --- |
| Google Fonts ou autre CDN | Requête tierce (vie privée), CSP élargie, dépendance réseau ; contraire à la consigne. |
| Polices statiques (un fichier par graisse) | Plus de fichiers et d'octets que deux fichiers variables. |
| Cormorant Garamond pour le texte courant | Déliés trop fins sur fond sombre, faible hauteur d'x : lisibilité insuffisante. |
| Fichiers italiques | Environ 50 Ko de plus pour une signature ; capitales espacées en Inter suffisent. |
| Framework CSS (Tailwind via bundle, Bootstrap) | Outillage supplémentaire ; réécriture de toutes les classes testées ; pour 5 feuilles de style, les jetons CSS natifs suffisent. |
| Vraies photos | Décision de l'utilisateur (illustrations GD) ; droits d'image. |
| `liip_imagine.webp.generate: true` | `getBrowserPath()` renvoie alors toujours l'URL du contrôleur : chaque image passe par PHP puis par une redirection (~2 s par requête en dev). |
| `format: webp` dans les jeux de filtres | Le chemin garde l'extension `.png` : type MIME faux avec `nosniff`. |
| Images de collection stockées sur `Category` | Changement d'entité et migration, exclus ; la miniature du produit le plus récent suffit. |
| Une requête d'image par catégorie | N + 1 requêtes ; une fonction de fenêtre MariaDB fait le travail en une requête. |
| Collections dans l'en-tête de chaque page | Requête (ou cache) sur chaque page pour un menu à deux entrées ; l'accueil et la barre du catalogue suffisent. |
| Menu mobile `<details>` / `<summary>` ou case à cocher CSS | Pas d'`aria-expanded` fiable (case à cocher) ; pas de fermeture par `Escape` ni à la navigation Turbo ; état ouvert conservé dans le cache Turbo. |
| Menu en panneau latéral modal | Piège à focus, `inert` et plus de JavaScript pour un menu de 5 liens. |
| Envoi automatique du formulaire de filtres au changement | Changement de contexte à la saisie (critère 3.2.2) ; le bouton « Appliquer » fonctionne aussi sans JavaScript. |
| Révélation des sections au défilement (IntersectionObserver ou `animation-timeline`) | Contenu masqué si le script échoue, prise en charge partielle, mouvement superflu. |
| Fourchette de prix, recherche texte | Interface ou requête disproportionnée pour 18 produits ; aucun index. |
| Filtres par tonalité, matériau, trous | Exigent des champs de caractéristiques, écartés par l'ADR 0001. |
| Rediriger la connexion vers `/` | Modifie `security.yaml`, exclu ; point ouvert. |
| Thème clair ou commutable | Double les jetons et les contrôles de contraste ; non demandé. |
| Habiller EasyAdmin aux couleurs Sylphéa | ADR 0005 : thème standard, entrée `admin` minimale ; seul le titre change. |
| Renommer la clé `localStorage` du son | Inutile : le son reste coupé par défaut pour tout nouveau visiteur. |
| Logo en image matricielle, ou mot-symbole en `<text>` SVG | Flou à certaines tailles ; un SVG externe ne charge pas la police web ; le texte HTML est accessible et traduisible. |
| Garder la cascade `style="--i"` | Bloquerait une future CSP sans `'unsafe-inline'` pour les styles ; mouvement jugé superflu dans la nouvelle direction. |

## Conséquences

- Aucune migration ; `workflow:dump order_process` inchangé ; aucune route ajoutée ni renommée ; CSP et Nginx inchangés (hors option `favicon.ico`).
- `CatalogueControllerTest::testAccueilRedirigeVersLeCatalogue` disparaît, remplacé par les tests de l'accueil. `IllustrationInstrumentGeneratorTest` passe au WebP.
- Les miniatures existantes en cache restent servies tant que `liip:imagine:cache:remove` n'a pas été lancé. Le nouveau nom de fichier (`v3`) protège les produits de démo, mais pas les images envoyées dans le back-office (inchangées, donc sans effet).
- Une première génération de `product_medium` passe une fois par PHP pour chaque image.
- Le nom « Sylphéa » apparaît dans le nom d'expéditeur des emails (paramètre partagé).

## Risques

| Risque | Parade |
| --- | --- |
| Régression d'un sélecteur ou libellé testé | Liste des classes et libellés à conserver (Contexte, point 6) ; suite complète en fin de phase ; aucun `li` dans une carte. |
| La règle globale `form:not(...)` déforme un nouveau formulaire | Exclusion explicite de `.filtres` ; pas de `ul` dans les filtres. |
| Lisibilité de Cormorant | Minimum 1,25 rem et graisse 500 ; Inter pour tout texte courant. |
| Or (accent) et ambre (avertissement) proches | Avertissement toujours accompagné d'un glyphe, d'un texte et d'un fond teinté ; jamais d'avertissement par la couleur seule. |
| Double téléchargement des polices (URL de préchargement différente de celle du CSS) | `asset()` donne le même chemin versionné que la réécriture d'AssetMapper ; contrôle dans l'onglet Réseau et test de présence du préchargement. |
| Menu resté ouvert après une navigation Turbo | Fermeture sur `turbo:before-cache` et à `connect()`. |
| Erreurs PHPStan après la réécriture du générateur | Baseline supprimée : corriger les types du générateur ; `composer phpstan` doit passer sans baseline (à vérifier). |
| `MapQueryString` ne convertit pas `enStock=1` en booléen | Test fonctionnel dédié ; à défaut, `?int` avec la contrainte `Choice([0, 1])`. |
| Favicon SVG non pris en charge par d'anciens Safari | Repli possible plus tard (`favicon.ico`, `apple-touch-icon.png`) ; point ouvert. |
| Textes fictifs de l'accueil pris pour des engagements réels | Mention de démonstration conservée dans le pied de page et la réassurance ; textes soumis à l'utilisateur. |
| Lenteur en dev (AssetMapper sert chaque fichier par PHP) | 5 feuilles et 2 polices au plus ; pas de fichier SVG externe pour les ornements. |

## Points ouverts (choix produit, non tranchés)

- Textes de la section « L'art du souffle » et de l'introduction du héros : à valider.
- Phase 4 (tri et « en stock ») : à confirmer ; options proposées : Nouveautés, Prix croissant, Prix décroissant, Nom.
- Redirection après connexion : `/catalogue` (actuel) ou la nouvelle page d'accueil (modifierait `security.yaml` et `SecuriteControllerTest`).
- Restylage de l'email de confirmation aux couleurs de Sylphéa.
- Repli de favicon pour d'anciens navigateurs (`favicon.ico`, `apple-touch-icon.png` 180 × 180).
- Traductions (anglais, allemand, néerlandais, déjà choisies) : la signature et l'accroche devront passer en clés de traduction le moment venu.
- `CLAUDE.md` § 1, `README.md` et `PLAN.md` : mis à jour le 2026-12-08 (le nom « Les Flûtes Magiques » n'apparaît plus qu'en historique). La mémoire `.claude/MEMORY.md` est mise à jour par la session principale.

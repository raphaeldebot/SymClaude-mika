# Étape intermédiaire — Refonte visuelle néon cyberpunk

- **Date** : 2026-12-02 11:59
- **Branche** : feature/12-design-neon

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Cadrage de la direction artistique avec l'utilisateur, orchestration, contrôle du catalogue de dev (18 produits, cartes rendues), rédaction de la fiche, mise à jour de `MEMORY.md` |
| dev-symfony | sonnet | Refonte CSS, polices auto-hébergées, contrôleurs Stimulus décoratifs, retouches de balisage des templates — terminé |
| verificateur | haiku | Lints, PHPUnit, asset map, HTTP, polices, contrôles statiques, intégrité des attributs fonctionnels — OK |

**Échecs et reprises** :
- `dev-symfony` a signalé un catalogue vide lors de son curl ; vérification de la session principale : 18 produits en base de dev et cartes bien rendues sur `/catalogue` (pas de problème).
- `verificateur` a laissé un fichier temporaire hors dépôt (`/tmp/claude-1000/cat.html`) : supprimé par la session principale.

## Fichier(s) modifié(s)

- `assets/styles/app.css` — supprimé
- `assets/styles/base.css` — créé
- `assets/styles/composants.css` — créé
- `assets/styles/animations.css` — créé
- `assets/app.js` — modifié
- `assets/fonts/orbitron-latin-wght-normal.woff2` — créé
- `assets/fonts/exo-2-latin-wght-normal.woff2` — créé
- `assets/fonts/LICENCES.md` — créé
- `assets/fonts/LICENSE-orbitron.txt` — créé
- `assets/fonts/LICENSE-exo-2.txt` — créé
- `assets/controllers/tilt_controller.js` — créé
- `assets/controllers/pop_controller.js` — créé
- `assets/controllers/starfield_controller.js` — créé
- `templates/base.html.twig` — modifié
- `templates/catalogue/liste.html.twig` — modifié
- `templates/catalogue/detail.html.twig` — modifié
- `templates/components/AddToCartButton.html.twig` — modifié
- `templates/components/CartCounter.html.twig` — modifié
- `templates/components/CartLive.html.twig` — modifié
- `templates/securite/connexion.html.twig` — modifié
- `templates/securite/inscription.html.twig` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_11-59_Design-neon-cyberpunk.md` — créé

## Résumé des changements

- Direction artistique : fond bleu nuit → violet, néon cyan et magenta, or/ambre pour prix et actions ; éléments « HUD » (coins coupés, bordures en dégradé conique, halos, lignes de scan, grille holographique, glyphes). Star Citizen n'est qu'une inspiration d'ambiance.
- Polices Orbitron (titres) et Exo 2 (texte), versions variables latin, auto-hébergées (`@font-face`, `font-display: swap`), licence SIL OFL 1.1 ; aucun appel à un CDN.
- Animations : grille en perspective, nébuleuse, scan, étoiles en canvas ; marque avec allumage néon, pulsation et glitch ; cartes en cascade, inclinaison 3D, reflet, bordure conique, zoom ; boutons pulsants avec état de chargement Live (`data-loading="addClass(chargement)"`) ; compteur qui « saute » ; flashs, entrée de page, barre Turbo néon.
- Accessibilité : focus en double anneau, `prefers-reduced-motion` coupe toutes les animations (CSS et contrôleurs JS), glyphes en plus des couleurs, `alt` et `aria-label` conservés, fond décoratif `aria-hidden`.
- Aucune logique PHP modifiée ; attributs fonctionnels (Live, CSRF, champs, routes) intacts.

## Raison

Demande de l'utilisateur : un design cyberpunk / science-fiction / fantasy néon avec des animations généreuses, avant l'étape 9.

## Vérification

Verdict de `verificateur` : **OK** — `lint:twig` (10 fichiers), `lint:container`, `lint:yaml`, `bin/phpunit` : 64 tests, 216 assertions ; polices, CSS et contrôleurs mappés par AssetMapper ; pages → 200, 9 cartes sur `/catalogue`, woff2 servi en `font/woff2` ; aucune référence externe, aucun `fetch(` ; bloc `prefers-reduced-motion` présent ; attributs fonctionnels intacts (comptes identiques avant/après) ; aucune modification dans `src/`. Rendu visuel non vérifié par les agents (pas de navigateur) : à valider par l'utilisateur.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (design), « Points ouverts » (filtre de catégories à brancher).

## Message de commit proposé

```
feat: refonte visuelle néon cyberpunk (polices auto-hébergées, animations, contrôleurs Stimulus décoratifs)
```

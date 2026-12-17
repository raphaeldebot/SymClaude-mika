# Liste de vérification manuelle dans le navigateur

Cette liste complète les tests automatisés (PHPUnit) du lot 16 du plan de refonte UX. Elle couvre ce qu'aucun test sans navigateur ne peut observer : rendu, largeurs, clavier réel, lecteur d'écran, mouvement, son, e-mail, back-office.

**Mode d'emploi.** Dérouler les sections dans l'ordre. Pour chaque ligne, cocher la case si le résultat attendu est observé ; sinon noter la page, la largeur et ce qui est observé (capture d'écran si possible).

## 0. Préparation

- [ ] Démarrer la pile : `DB_PORT=3307 docker compose up -d` (le port 3306 de l'hôte est souvent pris).
- [ ] Charger les données de démo : `docker compose exec php php bin/console doctrine:fixtures:load -n`.
- [ ] Vider le cache : `docker compose exec php php bin/console cache:clear`.
- [ ] Boutique : <http://localhost:8000> ; Mailpit (courriels) : <http://localhost:8025> ; phpMyAdmin : <http://localhost:8080>.
- [ ] Comptes de démo : ceux du `README.md` (section des comptes de démonstration : un administrateur et un client). Ne pas en créer d'autres pour cette liste, sauf l'inscription testée en 6.4.
- [ ] Navigateur : un Chromium récent (Chrome ou Edge) pour les outils ci-dessous ; refaire les parcours 2 et 3 dans Firefox, et si possible dans Safari (iOS) pour le tactile.

### Outils intégrés à utiliser

| Besoin | Outil | Comment |
|---|---|---|
| Largeurs d'écran | Mode appareil des DevTools | `F12`, puis `Ctrl+Maj+M` ; choisir « Responsive » et saisir la largeur (360, 390, 768, 1024, 1440, 1920) ; hauteur 800 sauf indication |
| Défilement horizontal | DevTools, console | Coller `document.documentElement.scrollWidth > document.documentElement.clientWidth` : doit renvoyer `false`. Le corps masque tout débordement : repérer aussi à l'œil un contenu rogné sur le bord droit |
| Zoom 200 % et 400 % | Navigateur | `Ctrl` + molette (ou menu), à partir d'une fenêtre de 1280 px de large : 200 % équivaut à 640 px, 400 % à 320 px |
| Mouvement réduit, contraste, couleurs forcées | DevTools, panneau « Rendering » | `Ctrl+Maj+P`, saisir « Show Rendering » ; régler `prefers-reduced-motion: reduce`, `prefers-contrast: more`, `forced-colors: active` |
| Sans JavaScript | DevTools | `Ctrl+Maj+P`, saisir « Disable JavaScript », puis recharger |
| Audit | Lighthouse (onglet « Lighthouse » des DevTools) | Catégories Accessibilité et Bonnes pratiques, appareil mobile puis ordinateur. Objectif : accessibilité 95 ou plus ; examiner chaque échec restant |
| Arbre d'accessibilité | DevTools, onglet « Accessibility » | Inspecter le nom, le rôle et l'état d'un contrôle |
| Réseau lent | DevTools, onglet « Network », « Slow 4G » | Voir 2.6 (états de chargement) |
| Lecteur d'écran | NVDA (Windows) ou Narrateur (`Win+Ctrl+Entrée`) | Voir 7 |

## 1. Contrôles transversaux, à refaire sur chaque largeur

Largeurs à tester : **360, 390, 768, 1024, 1440, 1920 px**. Pages : accueil `/`, catalogue `/catalogue`, une collection `/catalogue/categorie/<slug>`, une fiche produit, `/guide`, `/panier`, `/connexion`, `/inscription`.

Pour chaque page et chaque largeur :

- [ ] Aucun défilement horizontal de la page (commande de la console ci-dessus : `false`).
- [ ] Aucun texte rogné, superposé ou sorti de son cadre ; aucun bouton coupé par le bord de l'écran.
- [ ] Les images ne dépassent pas leur cadre et gardent leurs proportions.
- [ ] Les titres longs passent à la ligne sans déborder.
- [ ] Les cibles tactiles (boutons, liens de menu, puces, pagination, boutons « + » et « − ») mesurent au moins 44 px de haut (inspecter un élément, lire la taille dans la superposition de l'inspecteur).

### Cas particuliers par largeur

| Largeur | À vérifier |
|---|---|
| **360 px** | En-tête sur une seule ligne : marque, bouton « Menu » réduit à son icône, panier (avec son compteur) et bouton son, tous visibles et non rognés. Étapes de commande en deux colonnes (« Confirmation » ne déborde pas) |
| **390 px** | Même en-tête ; le bouton « Menu » n'a toujours que son icône (libellé exposé aux lecteurs d'écran) jusqu'à 447 px ; le libellé « Menu » apparaît à partir de 448 px |
| **768 px** | En-tête sur deux rangées (marque et recherche, puis navigation, compte, panier, son) ; si la navigation passe sur deux lignes, le contenu ne passe pas sous l'en-tête collant (appuyer sur `Tab` dans la page : l'élément focalisé reste visible, jamais masqué par l'en-tête) |
| **1024 px** | Fiche produit : visuel, instrument et informations en deux colonnes ; panier : lignes sur toute la largeur (le récapitulatif passe à droite seulement à partir de 1200 px) |
| **1440 px** | Contenu centré, largeur maximale de 72 rem ; panier : récapitulatif collant à droite de la liste |
| **1920 px** | Aucune zone étirée outre mesure ; marges latérales régulières |

## 2. Parcours public

### 2.1 Accueil `/`

- [ ] Le héros s'affiche (titre, deux boutons) ; le bouton « Voir les collections » descend vers la section « Les collections » sans que le titre de section soit masqué par l'en-tête collant.
- [ ] Le bouton secondaire du héros a un contour bien visible sur le fond vert.
- [ ] Les cartes « collections » : le texte reste lisible sur l'image (survoler et focaliser au clavier : contour doré net).
- [ ] « Nouveautés » : 1 colonne à 360 px, 2 colonnes à 768 px, 4 colonnes à partir de 1024 px (jamais 3 + 1).
- [ ] « Faites sonner une flûte » mène à la fiche, ancre sur l'instrument.

### 2.2 Recherche prédictive (en-tête, toutes les pages)

À 360 px, ouvrir d'abord le menu (bouton à trois traits) : la recherche est le premier élément du panneau.

- [ ] Saisir « oca » : des suggestions apparaissent sous le champ après un court délai, avec image, nom, collection, prix, disponibilité.
- [ ] Un point doré discret pulse pendant le chargement (sans déplacer le champ).
- [ ] `Flèche bas` / `Flèche haut` déplacent la sélection (contour doré, fond vert) ; `Entrée` ouvre l'option sélectionnée.
- [ ] `Échap` ferme la liste ; un second `Échap` efface le texte.
- [ ] La croix « Effacer la recherche » vide le champ et rend le focus au champ.
- [ ] « Voir tous les résultats » mène à `/catalogue?q=oca`.
- [ ] Saisir un terme sans résultat (« zzzz ») : message « Aucune pièce ne correspond… » et lien vers le catalogue.
- [ ] Clic ailleurs ou `Tab` hors du formulaire : la liste se ferme.
- [ ] Saisir une faute légère (« ocarnia ») : voir si la correction est proposée (selon l'avancement du lot 2b).
- [ ] Sans JavaScript : le champ fonctionne, `Entrée` mène à la page de résultats du catalogue.
- [ ] Avec NVDA/Narrateur : voir 7.

### 2.3 Menu de navigation et menu du compte

À 360 et 390 px :

- [ ] Le bouton « Menu » (icône à trois traits) ouvre le panneau ; il devient une croix ; `aria-expanded` passe à `true` (DevTools, onglet « Accessibility »).
- [ ] À l'ouverture, le focus entre dans le panneau (champ de recherche).
- [ ] `Échap` ferme le panneau et rend le focus au bouton « Menu ».
- [ ] `Tab` depuis le dernier élément du panneau le referme.
- [ ] Panneau très haut (zoom 400 % ou fenêtre de 250 px de haut) : le panneau défile, tous les liens restent atteignables.
- [ ] Le lien de la page courante est en doré (et en gras sur mobile).
- [ ] Sans JavaScript : le panneau reste déplié, le bouton « Menu » est masqué.

À 768 px et plus :

- [ ] Le bouton « Menu » est masqué ; la navigation est visible.
- [ ] Menu du compte : bouton « Bonjour, … » (connecté) ou « Mon espace » ; `Entrée`, `Espace` ou `Flèche bas` l'ouvrent ; `Flèches haut/bas`, `Début`, `Fin` parcourent les entrées ; `Échap` ferme et rend le focus au bouton ; `Tab` hors du menu le referme ; un clic extérieur le referme.

### 2.4 Catalogue et filtres dynamiques `/catalogue`

- [ ] Le compteur de résultats (« N pièces ») se met à jour à chaque changement de filtre, sans recharger la page.
- [ ] Saisie dans « Rechercher dans le catalogue » : résultats mis à jour après un court délai ; l'URL se met à jour (`?q=…`).
- [ ] « Trier par » : changement immédiat ; l'URL reçoit `tri=…`.
- [ ] Prix minimum et maximum : mise à jour après environ une demi-seconde ; saisir « abc » : message d'erreur sous le champ, sans décalage de la page.
- [ ] Case « En stock seulement » : changement immédiat.
- [ ] Une puce par filtre actif ; cliquer une puce retire le filtre ; « Réinitialiser les filtres » les retire tous.
- [ ] Recharger la page (`F5`) : les filtres, la page et le tri sont conservés (URL).
- [ ] Bouton Précédent du navigateur : revient à l'état précédent des filtres.
- [ ] Pas de saut de mise en page pendant le chargement : la grille s'atténue (aucune disparition brutale).
- [ ] Une combinaison sans résultat : message « Aucun résultat » avec conseils et boutons.
- [ ] Pagination (créer au besoin plus de 12 produits dans l'admin) : « Page X sur Y », liens numérotés, page courante marquée ; le changement de page ramène le début des résultats en vue.
- [ ] À 360 et 390 px : le panneau de filtres est replié derrière le bouton « Filtres (n) » ; il s'ouvre, `Échap` le ferme et rend le focus au bouton ; le bouton « Afficher les N résultats » le referme.
- [ ] Sans JavaScript : filtres dépliés, bouton « Appliquer » visible, la pagination fonctionne en liens ordinaires.

### 2.5 Fiche produit

- [ ] Fil d'Ariane à la bonne hauteur (cibles de 44 px) ; la page courante n'est pas un lien.
- [ ] Image nette (comparer 1x et écran haute densité), proportions conservées.
- [ ] Bouton « Ajouter au panier » : la coche et le message de confirmation apparaissent ; le compteur de l'en-tête change.
- [ ] Quantité : le champ refuse une valeur supérieure au stock.
- [ ] Produit en rupture : mention « Rupture de stock », bouton « Indisponible » désactivé.
- [ ] Instrument : voir 4.

### 2.6 États de chargement et d'erreur réseau

- [ ] Réseau « Slow 4G » : sur le catalogue, la grille s'atténue pendant la requête, puis se remet à jour ; aucun double rendu.
- [ ] Réseau « Offline » : une action Live (ajout au panier) n'efface pas la page ; l'erreur est gérée sans bloquer la navigation.

### 2.7 Panier `/panier`

- [ ] Ajouter deux produits ; quantité « + » et « − » : la ligne, le sous-total et le compteur de l'en-tête se mettent à jour sans recharger.
- [ ] À 360 px : image + nom, puis quantité, puis sous-total à gauche et « Retirer » à droite, sans chevauchement (tester un montant à quatre chiffres).
- [ ] À 768 px : la ligne tient sur une rangée (image, nom, quantité, total, retirer).
- [ ] À 1024 px : lignes sur la largeur ; à 1440 px : récapitulatif à droite, collant au défilement.
- [ ] « Vider le panier » ; « Retirer » ; message « Votre panier est vide » avec lien vers le catalogue.
- [ ] Quantité maximale atteinte : le bouton « + » est désactivé et un message l'explique.

## 3. Parcours des formulaires

### 3.1 Connexion `/connexion`

- [ ] Le champ e-mail reçoit le focus à l'arrivée ; les deux champs ont un libellé visible.
- [ ] Mauvais mot de passe : message d'erreur annoncé (`role="alert"`), champs marqués invalides (contour rouge-orangé, pas seulement la couleur).
- [ ] Le bouton « Afficher le mot de passe » bascule l'affichage et son état (`aria-pressed`).
- [ ] Le gestionnaire de mots de passe du navigateur remplit les champs ; le texte reste lisible (fond sombre, texte clair).

### 3.2 Inscription `/inscription`

- [ ] Les conditions du mot de passe sont listées avant la saisie ; elles passent de « ○ » à « ✓ » en cours de frappe.
- [ ] La jauge de robustesse et le message de correspondance s'actualisent ; le lecteur d'écran les annonce poliment.
- [ ] « Afficher les mots de passe » affiche les deux champs.
- [ ] Soumettre un formulaire incomplet : récapitulatif d'erreurs, erreurs sous chaque champ, ordre de focalisation cohérent.
- [ ] Une inscription valide fonctionne (avec une adresse de test que vous choisissez ; le mot de passe est à votre convenance).

## 4. Son et instrument

- [ ] À l'arrivée sur n'importe quelle page : **aucun son**, bouton son en position « coupé » (`aria-pressed="false"`, texte « Son coupé » visible à partir de 768 px).
- [ ] Survol d'une carte ou focus clavier sur une carte : aucun son tant que le son n'est pas activé.
- [ ] Bouton son : l'activer fait passer le libellé à « Son activé » (icône différente) ; recharger la page conserve le choix ; le couper le conserve aussi.
- [ ] Fiche produit, son coupé : un clic sur un trou n'émet aucun son et affiche l'invite « Activez le son pour jouer ».
- [ ] Fiche produit, son coupé : appuyer sur une touche de lettre (Q, S, D, F, G, H, J, K) **sans focus dans le panneau** ne déclenche rien (critère « raccourcis à une seule touche »). Avec le focus dans le panneau (cliquer un trou ou y arriver par `Tab`), les touches jouent la note.
- [ ] Son activé : les touches jouent la note depuis n'importe où sur la page, sauf dans un champ de saisie (taper « qsdf » dans la recherche ne joue rien).
- [ ] Trous au clavier : `Tab` atteint chaque trou ; `Entrée` ou `Espace` joue une note brève.
- [ ] Souris et tactile : appui prolongé, glissement d'un trou à l'autre (glissando), relâchement hors du trou : la note s'arrête (aucune note bloquée) ; perte de focus de la fenêtre ou changement d'onglet : tout s'arrête.
- [ ] « Écouter la mélodie » : démarre, un second appui l'arrête (état `aria-pressed`).
- [ ] Mouvement réduit (panneau « Rendering ») : aucune petite note flottante, liseré fixe à la place de l'onde.

## 5. Commande, paiement factice et e-mail

Connecté avec le compte client de démo, panier non vide.

### 5.1 Commande `/commande`

- [ ] Indicateur d'étapes : « Livraison » est l'étape en cours ; à 360 px, deux colonnes.
- [ ] Tous les champs ont un libellé ; l'autofocus va au premier champ en erreur après un envoi invalide.
- [ ] Code postal : refuse autre chose que 4 chiffres ; message d'erreur relié au champ.
- [ ] Soumettre : le bouton est verrouillé et le message « Envoi de la commande en cours… » apparaît (pas de double envoi).

### 5.2 Les trois scénarios de paiement (page « Banque factice »)

Refaire le parcours trois fois (un nouveau panier à chaque fois).

- [ ] **Simuler Succès** : la commande passe à « Payée » ; message de succès ; stock du produit diminué (vérifier dans l'admin) ; un e-mail de confirmation arrive dans Mailpit (<http://localhost:8025>) : objet, lignes de la commande, total, lien vers la commande ; lisible aussi en texte seul et en largeur étroite.
- [ ] **Simuler Échec (fonds insuffisants)** : retour à la page de la commande avec un message d'échec annoncé ; la commande reste « En attente de paiement » ; le paiement peut être relancé ; aucun e-mail.
- [ ] **Simuler Abandon** : la commande passe à « Annulée » ; aucun stock décompté ; aucun e-mail.
- [ ] Les trois boutons sont distincts sans la couleur seule (libellés différents) ; les textes d'aide sont lus avec chaque bouton (`aria-describedby`).
- [ ] Rejouer le succès sur une commande déjà payée (bouton Précédent puis renvoi) : aucune seconde décrémentation du stock ni second e-mail.
- [ ] Compte : « Mes commandes » liste les commandes avec leur statut (pictogramme + texte) ; à 360 px, le tableau défile horizontalement dans son cadre et ce cadre est atteignable au clavier.

## 6. Back-office `/admin`

Se connecter à la boutique avec le compte administrateur de démo, puis ouvrir `/admin`.

- [ ] Un client non administrateur reçoit une page d'erreur 403 sur `/admin`.
- [ ] Tableau de bord : indicateurs, graphiques (barres avec légende), tableaux « Dernières commandes » et « Produits à réapprovisionner ». À 360 px, les tableaux défilent dans leur cadre et le cadre se focalise au clavier.
- [ ] Les badges de statut ont un texte lisible, en thème clair **et** en thème sombre (bouton de bascule d'EasyAdmin).
- [ ] Menu latéral : lien actif repéré par une barre dorée ; focus doré visible ; à 360 px, le bouton de menu ouvre et ferme le volet.
- [ ] **Produit avec image** : Produits, « Ajouter » ; renseigner nom, description, prix en euros, stock, catégorie ; choisir une image JPEG ou WebP ; enregistrer ; la miniature apparaît dans la liste ; modifier le produit : l'aperçu de l'image est affiché, la taille reste contenue ; la fiche publique affiche l'image.
- [ ] Image trop lourde ou d'un mauvais type : message d'erreur clair, rien n'est enregistré.
- [ ] Badges de stock (rupture, faible, ok) et d'activité (actif, inactif) ; produit désactivé : absent du catalogue public.
- [ ] Suppression d'un produit déjà commandé : refusée avec un message.
- [ ] Commandes (lecture seule) : badge d'origine, transitions « Expédier », « Annuler », « Rembourser » avec page de confirmation ; paiement manuel.
- [ ] Utilisateurs : pas de création, pas de suppression ; ses propres rôles ne sont pas modifiables.
- [ ] Les formulaires s'envoient sans erreur de jeton CSRF (créer, modifier, supprimer).
- [ ] Aucune ressource externe dans l'onglet « Network » (ni police, ni script, ni CDN).
- [ ] Zoom 200 % : l'interface reste utilisable (contenu atteignable, pas de perte).

## 7. Clavier seul et lecteur d'écran

### 7.1 Clavier (sans souris)

- [ ] Premier `Tab` après le chargement : le lien « Aller au contenu » apparaît en haut à gauche, bien contrasté ; `Entrée` place le focus au début du contenu principal (le premier `Tab` suivant atteint le premier contrôle du contenu, pas l'en-tête).
- [ ] Ordre de tabulation de l'en-tête : marque, « Menu » (mobile), recherche, navigation, compte, panier, bouton son.
- [ ] Un contour doré de 2 px reste visible sur chaque élément focalisé : liens, boutons, champs, cartes de produits (le contour entoure toute la carte), puces, pagination, trous de l'instrument.
- [ ] Aucun piège de focus : on peut toujours quitter menu, panneau de filtres, liste de suggestions et menu du compte (`Échap` ou `Tab`).
- [ ] Après chaque `Échap`, le focus revient au bouton qui a ouvert l'élément.
- [ ] Le focus n'est jamais masqué par l'en-tête collant lors du défilement (tester en tabulant à travers une longue page, à 768 px et à 1440 px).

### 7.2 Lecteur d'écran (NVDA ou Narrateur)

- [ ] Repères : bandeau, navigation principale, compte, recherche, contenu principal, pied de page ; navigations nommées de façon distincte.
- [ ] Titres : un seul niveau 1 par page ; la liste des titres (`H` dans NVDA) suit une hiérarchie sans saut.
- [ ] Recherche : annonce « zone de liste déroulante » ; à la frappe, annonce du nombre de suggestions ; `Flèche bas` annonce chaque option (nom, collection, prix, disponibilité).
- [ ] Catalogue : à chaque filtre, le nouveau compteur est annoncé.
- [ ] Panier : à chaque changement de quantité ou retrait, l'état (« Panier : N articles, sous-total … ») est annoncé.
- [ ] Ajout au panier : le message de confirmation est annoncé.
- [ ] Compteur du panier : lu « Panier, N articles ».
- [ ] Un message d'erreur de formulaire est annoncé immédiatement.
- [ ] Boutons « + », « − », « Retirer » : lus avec le nom du produit.
- [ ] Image décorative non lue ; image de produit lue avec son nom.

## 8. Préférences système et mode dégradé

- [ ] `prefers-reduced-motion: reduce` : plus d'entrée animée du héros, plus de soulèvement des cartes, pas de défilement doux, pas de pulsation ; les messages d'ajout au panier restent affichés (ils ne s'effacent plus d'eux-mêmes).
- [ ] `prefers-contrast: more` : le texte discret passe à la couleur du texte principal ; les bordures se renforcent.
- [ ] `forced-colors: active` : tout reste lisible ; la page courante, la pagination courante et l'étape courante restent repérables (soulignement ou contour épais) ; les ornements décoratifs sont masqués.
- [ ] Sans JavaScript : accueil, catalogue (formulaire GET), fiche, panier (lecture), connexion, inscription et commande restent utilisables ; les composants dynamiques se dégradent proprement.
- [ ] Zoom 200 % et 400 % (320 px de large) : aucune perte de contenu, pas de défilement horizontal (hors tableaux de données), menu accessible.
- [ ] Texte agrandi dans les paramètres du navigateur (taille de police 200 %) : rien ne se chevauche.
- [ ] Orientation paysage d'un téléphone (hauteur environ 360 px) : l'en-tête n'est plus collant ; le contenu reste atteignable.

## 9. Pages d'erreur

- [ ] `/une-page-qui-n-existe-pas` : page « Page introuvable » (en mode production). En développement, la page détaillée de Symfony s'affiche à la place : utiliser alors les aperçus ci-dessous.
- [ ] En développement : <http://localhost:8000/_error/404>, `/_error/403`, `/_error/500` affichent les pages du thème.
- [ ] Ces pages : un seul titre, illustration, boutons « Retour à l'accueil » et « Découvrir le catalogue » ; lisibles de 360 à 1920 px ; le contraste du grand code d'erreur n'est pas un texte à lire (il est masqué aux lecteurs d'écran).
- [ ] Un produit inexistant (`/produit/` suivi d'un identifiant inventé) : 404 du thème, sans compteur de panier.

## 10. Lighthouse (par page)

Lancer l'audit « Accessibilité » en mode mobile puis ordinateur sur : `/`, `/catalogue`, une collection, une fiche, `/guide`, `/connexion`, `/inscription`, `/panier`.

- [ ] Score d'accessibilité de 95 ou plus sur chaque page ; noter les échecs restants.
- [ ] Aucun échec de contraste signalé (voir aussi `docs/architecture/decisions/0006-identite-visuelle-sylphea.md` pour le tableau des contrastes).
- [ ] Aucun échec « les éléments focalisables ne doivent pas être masqués » ni « cibles tactiles trop petites ».
- [ ] Bonnes pratiques : aucune erreur dans la console du navigateur.

## Compte rendu

| Date | Navigateur et version | Largeurs testées | Sections non cochées (avec constat) |
|---|---|---|---|
| | | | |

import { Controller } from '@hotwired/stimulus';

/*
 * Menu utilisateur de l'en-tête (motif « disclosure » : bouton aria-expanded + aria-controls, puis une
 * liste de liens ; pas de role="menu"). Sur le bureau la liste est une fenêtre sous le bouton ; sous 48 rem
 * le CSS masque le bouton et garde les entrées à plat dans le panneau mobile.
 *
 * Amélioration progressive : sans JavaScript la liste reste dépliée (l'attribut data-menu-compte-pret
 * n'est posé qu'à la connexion du contrôleur).
 *
 * Clavier : Entrée/Espace ou Flèche bas ouvrent ; flèches haut/bas, Début et Fin parcourent les entrées ;
 * Échap ferme et rend le focus au bouton ; Tab hors du menu ou clic extérieur le referme.
 */
const ENTREES = 'a[href], button:not([disabled])';

export default class extends Controller {
    static targets = ['bouton', 'liste'];

    connect() {
        this.fermerHorsMenu = this.fermerHorsMenu.bind(this);
        this.surTouche = this.surTouche.bind(this);
        this.surPerteFocus = this.surPerteFocus.bind(this);
        this.fermerSansFocus = () => this.fermer();
        this.element.setAttribute('data-menu-compte-pret', '');
        this.fermer();
        document.addEventListener('click', this.fermerHorsMenu);
        document.addEventListener('keydown', this.surTouche);
        this.element.addEventListener('focusout', this.surPerteFocus);
        // Pas d'état ouvert dans le cache Turbo
        document.addEventListener('turbo:before-cache', this.fermerSansFocus);
    }

    disconnect() {
        document.removeEventListener('click', this.fermerHorsMenu);
        document.removeEventListener('keydown', this.surTouche);
        this.element.removeEventListener('focusout', this.surPerteFocus);
        document.removeEventListener('turbo:before-cache', this.fermerSansFocus);
    }

    basculer() {
        this.estOuvert() ? this.fermer() : this.ouvrir();
    }

    estOuvert() {
        return this.element.hasAttribute('data-menu-compte-ouvert');
    }

    entrees() {
        return this.hasListeTarget ? Array.from(this.listeTarget.querySelectorAll(ENTREES)) : [];
    }

    ouvrir(focaliserPremier = false) {
        this.element.setAttribute('data-menu-compte-ouvert', '');
        this.boutonTarget.setAttribute('aria-expanded', 'true');
        if (focaliserPremier) {
            // La liste devient visible : le focus y entre après la mise à jour de la visibilité
            requestAnimationFrame(() => {
                const premiere = this.entrees()[0];
                if (premiere && this.estOuvert()) {
                    premiere.focus();
                }
            });
        }
    }

    fermer() {
        this.element.removeAttribute('data-menu-compte-ouvert');
        if (this.hasBoutonTarget) {
            this.boutonTarget.setAttribute('aria-expanded', 'false');
        }
    }

    surTouche(event) {
        const dansMenu = this.element.contains(document.activeElement);
        if ('Escape' === event.key && this.estOuvert()) {
            this.fermer();
            if (dansMenu) {
                this.boutonTarget.focus();
            }
            return;
        }
        if (!dansMenu) {
            return;
        }
        const surBouton = document.activeElement === this.boutonTarget;
        if (surBouton && 'ArrowDown' === event.key) {
            event.preventDefault();
            this.ouvrir(true);
            return;
        }
        if (!this.estOuvert() || surBouton) {
            return;
        }
        const entrees = this.entrees();
        const index = entrees.indexOf(document.activeElement);
        let cible = null;
        if ('ArrowDown' === event.key) {
            cible = entrees[(index + 1) % entrees.length];
        } else if ('ArrowUp' === event.key) {
            cible = index <= 0 ? entrees[entrees.length - 1] : entrees[index - 1];
        } else if ('Home' === event.key) {
            cible = entrees[0];
        } else if ('End' === event.key) {
            cible = entrees[entrees.length - 1];
        }
        if (cible) {
            event.preventDefault();
            cible.focus();
        }
    }

    surPerteFocus(event) {
        // Le focus sort du menu (Tab depuis la dernière entrée, clic ailleurs) : on referme
        if (this.estOuvert() && event.relatedTarget && !this.element.contains(event.relatedTarget)) {
            this.fermer();
        }
    }

    fermerHorsMenu(event) {
        if (this.estOuvert() && !this.element.contains(event.target)) {
            this.fermer();
        }
    }
}

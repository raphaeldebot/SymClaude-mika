import { Controller } from '@hotwired/stimulus';

/*
 * Menu mobile : replie le panneau (recherche, navigation, compte) sous 48 rem (le CSS le garde déplié au-delà).
 * Amélioration progressive : sans JavaScript, le panneau reste déplié (l'attribut data-menu-pret
 * n'est posé qu'à la connexion du contrôleur).
 *
 * Clavier et focus : à l'ouverture le focus entre dans le panneau (premier élément focalisable) ;
 * Échap ferme et rend le focus au bouton ; quitter le panneau avec Tab le referme (sans voler le focus).
 */
const FOCALISABLES = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled])';

export default class extends Controller {
    static targets = ['bouton', 'panneau'];

    connect() {
        this.fermerHorsPanneau = this.fermerHorsPanneau.bind(this);
        this.surTouche = this.surTouche.bind(this);
        this.surPerteFocus = this.surPerteFocus.bind(this);
        this.fermerSansFocus = () => this.fermer();
        this.element.setAttribute('data-menu-pret', '');
        this.fermer();
        document.addEventListener('click', this.fermerHorsPanneau);
        document.addEventListener('keydown', this.surTouche);
        this.element.addEventListener('focusout', this.surPerteFocus);
        // Pas d'état ouvert dans le cache Turbo
        document.addEventListener('turbo:before-cache', this.fermerSansFocus);
    }

    disconnect() {
        document.removeEventListener('click', this.fermerHorsPanneau);
        document.removeEventListener('keydown', this.surTouche);
        this.element.removeEventListener('focusout', this.surPerteFocus);
        document.removeEventListener('turbo:before-cache', this.fermerSansFocus);
    }

    basculer() {
        this.estOuvert() ? this.fermer() : this.ouvrir();
    }

    estOuvert() {
        return this.element.hasAttribute('data-menu-ouvert');
    }

    ouvrir() {
        this.element.setAttribute('data-menu-ouvert', '');
        this.boutonTarget.setAttribute('aria-expanded', 'true');
        // Le panneau devient visible : le focus y entre après la mise à jour de la visibilité
        requestAnimationFrame(() => {
            const premier = this.hasPanneauTarget ? this.panneauTarget.querySelector(FOCALISABLES) : null;
            if (premier && this.estOuvert()) {
                premier.focus();
            }
        });
    }

    fermer() {
        this.element.removeAttribute('data-menu-ouvert');
        if (this.hasBoutonTarget) {
            this.boutonTarget.setAttribute('aria-expanded', 'false');
        }
    }

    surTouche(event) {
        if (event.key === 'Escape' && this.estOuvert()) {
            const focusDansPanneau = this.hasPanneauTarget && this.panneauTarget.contains(document.activeElement);
            this.fermer();
            // Le focus revient au bouton, qui reste atteignable (le panneau fermé n'est plus focalisable)
            if (focusDansPanneau || document.activeElement === document.body || this.element.contains(document.activeElement)) {
                this.boutonTarget.focus();
            }
        }
    }

    surPerteFocus(event) {
        // Le focus sort de l'en-tête (Tab depuis le dernier élément, clic ailleurs) : on referme
        if (this.estOuvert() && event.relatedTarget && !this.element.contains(event.relatedTarget)) {
            this.fermer();
        }
    }

    fermerHorsPanneau(event) {
        if (this.estOuvert() && !this.element.contains(event.target)) {
            this.fermer();
        }
    }
}

import { Controller } from '@hotwired/stimulus';

/*
 * Menu mobile : replie la navigation sous 48 rem (le CSS la garde dépliée au-delà).
 * Amélioration progressive : sans JavaScript, la navigation reste dépliée (l'attribut
 * data-menu-pret n'est posé qu'à la connexion du contrôleur).
 */
export default class extends Controller {
    static targets = ['bouton', 'panneau'];

    connect() {
        this.fermerHorsPanneau = this.fermerHorsPanneau.bind(this);
        this.surTouche = this.surTouche.bind(this);
        this.fermer = this.fermer.bind(this);
        this.element.setAttribute('data-menu-pret', '');
        this.fermer();
        document.addEventListener('click', this.fermerHorsPanneau);
        document.addEventListener('keydown', this.surTouche);
        // Pas d'état ouvert dans le cache Turbo
        document.addEventListener('turbo:before-cache', this.fermer);
    }

    disconnect() {
        document.removeEventListener('click', this.fermerHorsPanneau);
        document.removeEventListener('keydown', this.surTouche);
        document.removeEventListener('turbo:before-cache', this.fermer);
    }

    basculer() {
        this.element.hasAttribute('data-menu-ouvert') ? this.fermer() : this.ouvrir();
    }

    ouvrir() {
        this.element.setAttribute('data-menu-ouvert', '');
        this.boutonTarget.setAttribute('aria-expanded', 'true');
    }

    fermer() {
        this.element.removeAttribute('data-menu-ouvert');
        if (this.hasBoutonTarget) {
            this.boutonTarget.setAttribute('aria-expanded', 'false');
        }
    }

    surTouche(event) {
        if (event.key === 'Escape' && this.element.hasAttribute('data-menu-ouvert')) {
            this.fermer();
            this.boutonTarget.focus();
        }
    }

    fermerHorsPanneau(event) {
        if (this.element.hasAttribute('data-menu-ouvert') && !this.element.contains(event.target)) {
            this.fermer();
        }
    }
}

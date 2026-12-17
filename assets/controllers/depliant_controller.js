import { Controller } from '@hotwired/stimulus';

/*
 * Panneau repliable (filtres du catalogue sur mobile). Interactions locales seulement : tout le reste
 * (filtres, compteur, pagination) est du composant Live CatalogueProduits, sans fetch manuel.
 *
 * Amélioration progressive : sans JavaScript le panneau reste déplié ; l'attribut data-depliant-pret n'est
 * posé qu'à la connexion du contrôleur (le CSS ne replie que dans ce cas, et seulement sous 48 rem).
 *
 * Live remplace le DOM à chaque rendu et efface les attributs posés par script : l'état (ouvert ou non)
 * vit dans le contrôleur et est réappliqué après chaque rendu (événement render:finished).
 * Échap ferme le panneau et rend le focus au bouton.
 */
export default class extends Controller {
    static targets = ['bouton', 'panneau', 'cible'];

    connect() {
        this.ouvert = false;
        this.surTouche = this.surTouche.bind(this);
        this.fermerSansFocus = () => this.fermer();
        document.addEventListener('keydown', this.surTouche);
        // Pas d'état ouvert dans le cache Turbo
        document.addEventListener('turbo:before-cache', this.fermerSansFocus);
        this.synchroniser();
    }

    disconnect() {
        document.removeEventListener('keydown', this.surTouche);
        document.removeEventListener('turbo:before-cache', this.fermerSansFocus);
    }

    // Appelé par data-action="live:connect->depliant#surConnexionLive" sur la racine du composant
    surConnexionLive(event) {
        const composant = event.detail && event.detail.component;
        if (composant) {
            composant.on('render:finished', () => this.synchroniser());
        }
    }

    basculer() {
        this.ouvert = !this.ouvert;
        this.synchroniser();
    }

    fermer() {
        if (this.ouvert) {
            this.ouvert = false;
            this.synchroniser();
        }
    }

    // Ramène le début des résultats en vue (changement de page : la grille se renouvelle sur place)
    versCible() {
        if (this.hasCibleTarget) {
            this.cibleTarget.scrollIntoView({ block: 'start' });
        }
    }

    surTouche(event) {
        if ('Escape' === event.key && this.ouvert) {
            const dansPanneau = this.element.contains(document.activeElement);
            this.fermer();
            if (dansPanneau && this.hasBoutonTarget) {
                this.boutonTarget.focus();
            }
        }
    }

    synchroniser() {
        this.element.setAttribute('data-depliant-pret', '');
        this.element.toggleAttribute('data-depliant-ouvert', this.ouvert);
        if (this.hasBoutonTarget) {
            this.boutonTarget.setAttribute('aria-expanded', this.ouvert ? 'true' : 'false');
        }
    }
}

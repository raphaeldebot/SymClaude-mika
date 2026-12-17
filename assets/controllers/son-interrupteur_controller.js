import { Controller } from '@hotwired/stimulus';
import { basculer, estActif, initialiser } from '../lib/flute_synth.js';

/*
 * Bouton son de l'en-tête (coupé par défaut, aucun son automatique). L'état est relu à chaque connexion,
 * ce qui le garde cohérent après une navigation Turbo. Les icônes (SVG en ligne) sont
 * affichées par le CSS selon aria-pressed ; le texte visible « Son coupé » / « Son activé » est
 * le nom accessible (aria-pressed porte l'état de bascule, title l'action).
 */
export default class extends Controller {
    static targets = ['etat'];

    connect() {
        this.maj = this.maj.bind(this);
        window.addEventListener('son:changement', this.maj);
        initialiser();
        this.maj();
    }

    disconnect() {
        window.removeEventListener('son:changement', this.maj);
    }

    basculer() {
        basculer();
    }

    maj() {
        const actif = estActif();
        const libelle = actif ? 'Couper les sons' : 'Activer les sons';
        this.element.setAttribute('aria-pressed', actif ? 'true' : 'false');
        this.element.title = libelle;
        if (this.hasEtatTarget) {
            this.etatTarget.textContent = actif ? 'activé' : 'coupé';
        }
        this.element.classList.toggle('actif', actif);
    }
}

/* stimulusFetch: 'lazy' */

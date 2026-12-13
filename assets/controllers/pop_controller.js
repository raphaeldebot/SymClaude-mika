import { Controller } from '@hotwired/stimulus';

/*
 * Rejoue une animation « pop » quand le texte de l'élément change (compteur du panier).
 * Purement décoratif : l'animation est coupée par le CSS si prefers-reduced-motion.
 */
export default class extends Controller {
    connect() {
        this.observer = new MutationObserver(() => this.rejouer());
        this.observer.observe(this.element, { childList: true, characterData: true, subtree: true });
    }

    disconnect() {
        this.observer?.disconnect();
    }

    rejouer() {
        this.element.classList.remove('pop');
        // Force un recalcul de style pour relancer l'animation CSS.
        void this.element.offsetWidth;
        this.element.classList.add('pop');
    }
}

/* stimulusFetch: 'lazy' */

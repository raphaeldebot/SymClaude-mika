import { Controller } from '@hotwired/stimulus';

/*
 * Bascule « Afficher / masquer le mot de passe » d'un champ unique (connexion).
 * Amélioration progressive : le bouton est masqué sans JavaScript. Le champ redevient toujours de type
 * « password » à la soumission et avant l'instantané Turbo, pour ne pas gêner les gestionnaires de mots de passe.
 */
export default class extends Controller {
    static targets = ['champ', 'bascule'];

    connect() {
        this.masquer = this.masquer.bind(this);
        this.viderEtMasquer = this.viderEtMasquer.bind(this);
        this.formulaire = this.element.closest('form');
        this.formulaire?.addEventListener('submit', this.masquer);
        document.addEventListener('turbo:before-cache', this.viderEtMasquer);
        this.basculeTarget.hidden = false;
    }

    disconnect() {
        this.formulaire?.removeEventListener('submit', this.masquer);
        document.removeEventListener('turbo:before-cache', this.viderEtMasquer);
    }

    basculer() {
        const afficher = this.basculeTarget.getAttribute('aria-pressed') !== 'true';
        this.champTarget.type = afficher ? 'text' : 'password';
        this.basculeTarget.setAttribute('aria-pressed', afficher ? 'true' : 'false');
        this.basculeTarget.textContent = afficher ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
    }

    masquer() {
        this.champTarget.type = 'password';
        this.basculeTarget.setAttribute('aria-pressed', 'false');
        this.basculeTarget.textContent = 'Afficher le mot de passe';
    }

    viderEtMasquer() {
        this.masquer();
        this.champTarget.value = '';
    }
}

/* stimulusFetch: 'lazy' */

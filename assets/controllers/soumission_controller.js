import { Controller } from '@hotwired/stimulus';

/*
 * Anti double clic : au moment de l'envoi, le bouton est désactivé et un message d'attente est annoncé.
 * Sans JavaScript, le formulaire reste pleinement fonctionnel (le serveur reste l'autorité : empreinte du panier,
 * jeton CSRF, limiteur de commandes).
 */
export default class extends Controller {
    static targets = ['bouton', 'message'];

    connect() {
        // Retour arrière (cache de navigation) : le formulaire redevient utilisable.
        this.restaurer = () => this.liberer();
        window.addEventListener('pageshow', this.restaurer);
    }

    disconnect() {
        window.removeEventListener('pageshow', this.restaurer);
    }

    verrouiller(event) {
        if (this.verrouille) {
            event.preventDefault();
            return;
        }
        this.verrouille = true;
        // Désactivation après l'envoi : un bouton désactivé pendant l'évènement pourrait annuler la soumission.
        window.setTimeout(() => {
            this.boutonTargets.forEach((bouton) => { bouton.disabled = true; bouton.setAttribute('aria-busy', 'true'); });
            this.messageTargets.forEach((message) => { message.hidden = false; });
        }, 0);
    }

    liberer() {
        this.verrouille = false;
        this.boutonTargets.forEach((bouton) => { bouton.disabled = false; bouton.removeAttribute('aria-busy'); });
        this.messageTargets.forEach((message) => { message.hidden = true; });
    }
}

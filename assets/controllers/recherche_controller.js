import { Controller } from '@hotwired/stimulus';

/*
 * Recherche prédictive de l'en-tête : interactions locales du motif WAI-ARIA « combobox with listbox popup ».
 * Les suggestions viennent du composant Live RechercheEntete (aucun fetch manuel) ; ce contrôleur gère seulement :
 *   - flèches haut/bas (avec retour au début/à la fin), Entrée (ouvre l'option active), Échap (ferme, puis efface) ;
 *   - fermeture au clic extérieur, à la perte du focus et avant la mise en cache Turbo ;
 *   - la croix d'effacement, aria-expanded / aria-activedescendant / aria-selected après chaque rendu Live.
 * Début et Fin restent à l'édition du texte (comportement attendu d'un champ de saisie).
 * Sans JavaScript : le formulaire GET vers /catalogue fonctionne seul.
 *
 * Résultats obsolètes : Live n'annule pas la requête en cours, il envoie la suivante à sa réponse (une seule
 * requête en vol). Une réponse intermédiaire peut donc s'afficher un instant ; le contrôleur l'atténue
 * (data-obsolete) tant qu'elle ne correspond plus à la saisie, et la dernière réponse correspond toujours au dernier texte.
 */
export default class extends Controller {
    static targets = ['champ', 'popup', 'liste', 'efface'];

    connect() {
        this.ouvert = false;
        this.actif = -1;
        this.surClicExterieur = this.surClicExterieur.bind(this);
        this.surPerteFocus = this.surPerteFocus.bind(this);
        this.fermerSansFocus = () => this.fermer();
        this.surChoixSouris = (event) => {
            // Garde le focus dans le champ : un clic sur une option ne déclenche pas de perte de focus
            if (event.target.closest('[role="option"], .recherche-tout')) {
                event.preventDefault();
            }
        };
        document.addEventListener('click', this.surClicExterieur);
        document.addEventListener('turbo:before-cache', this.fermerSansFocus);
        this.element.addEventListener('focusout', this.surPerteFocus);
        this.element.addEventListener('mousedown', this.surChoixSouris);
        this.synchroniser();
    }

    disconnect() {
        document.removeEventListener('click', this.surClicExterieur);
        document.removeEventListener('turbo:before-cache', this.fermerSansFocus);
        this.element.removeEventListener('focusout', this.surPerteFocus);
        this.element.removeEventListener('mousedown', this.surChoixSouris);
    }

    // Appelé par data-action="live:connect->recherche#surConnexionLive" sur le formulaire
    surConnexionLive(event) {
        const composant = event.detail && event.detail.component;
        if (!composant) {
            return;
        }
        composant.on('render:finished', () => {
            this.actif = -1;
            this.synchroniser();
        });
        // aria-busy sur la liste pendant la requête
        composant.on('loading.state:started', () => this.listeTarget.setAttribute('aria-busy', 'true'));
        composant.on('loading.state:finished', () => this.listeTarget.setAttribute('aria-busy', 'false'));
    }

    saisie() {
        this.ouvert = true;
        this.actif = -1;
        this.synchroniser();
    }

    ouvrir() {
        if (!this.ouvert) {
            this.ouvert = true;
            this.synchroniser();
        }
    }

    fermer() {
        this.ouvert = false;
        this.actif = -1;
        this.synchroniser();
    }

    effacer() {
        this.champTarget.value = '';
        // Déclenche la mise à jour du modèle Live (data-model) comme une vraie saisie
        this.champTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.champTarget.focus();
    }

    touche(event) {
        const options = this.options();
        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                this.ouvert = true;
                this.deplacer(options, 1);
                break;
            case 'ArrowUp':
                event.preventDefault();
                this.ouvert = true;
                this.deplacer(options, -1);
                break;
            case 'Enter':
                // Option active : on suit son lien (visite Turbo) ; sinon, soumission normale du formulaire
                if (this.ouvert && this.actif >= 0 && options[this.actif]) {
                    event.preventDefault();
                    options[this.actif].click();
                }
                break;
            case 'Escape':
                if (this.fenetreVisible()) {
                    event.preventDefault();
                    this.fermer();
                } else if (this.champTarget.value !== '') {
                    event.preventDefault();
                    this.effacer();
                }
                break;
            default:
                break;
        }
    }

    options() {
        return this.hasListeTarget ? Array.from(this.listeTarget.querySelectorAll('[role="option"]')) : [];
    }

    deplacer(options, sens) {
        if (0 === options.length) {
            this.synchroniser();
            return;
        }
        if (this.actif < 0) {
            this.actif = sens > 0 ? 0 : options.length - 1;
        } else {
            this.actif = (this.actif + sens + options.length) % options.length;
        }
        this.synchroniser();
        options[this.actif].scrollIntoView({ block: 'nearest' });
    }

    // La fenêtre est visible quand le serveur a rendu du contenu et que l'utilisateur ne l'a pas fermée
    fenetreVisible() {
        return this.ouvert && this.hasPopupTarget && this.popupTarget.dataset.contenu === 'oui';
    }

    synchroniser() {
        if (!this.hasChampTarget || !this.hasPopupTarget) {
            return;
        }
        const options = this.options();
        const champ = this.champTarget;
        const rendu = this.popupTarget.dataset.requete !== undefined && (this.listeTarget.children.length > 0 || this.popupTarget.querySelector('.recherche-message'));
        this.popupTarget.dataset.contenu = rendu ? 'oui' : 'non';
        const visible = this.fenetreVisible();

        this.popupTarget.hidden = !visible;
        champ.setAttribute('aria-expanded', visible ? 'true' : 'false');

        // Réponse obsolète : le texte a changé depuis la requête dont on affiche le résultat
        if (visible && this.popupTarget.dataset.requete !== champ.value.trim().slice(0, 80)) {
            this.popupTarget.setAttribute('data-obsolete', '');
        } else {
            this.popupTarget.removeAttribute('data-obsolete');
        }

        options.forEach((option, index) => {
            option.setAttribute('aria-selected', index === this.actif && visible ? 'true' : 'false');
        });
        if (visible && this.actif >= 0 && options[this.actif]) {
            champ.setAttribute('aria-activedescendant', options[this.actif].id);
        } else {
            champ.removeAttribute('aria-activedescendant');
        }

        if (this.hasEffaceTarget) {
            this.effaceTarget.hidden = '' === champ.value;
        }
    }

    surClicExterieur(event) {
        if (this.ouvert && !this.element.contains(event.target)) {
            this.fermer();
        }
    }

    surPerteFocus(event) {
        // Le focus sort du formulaire de recherche (Tab, clic ailleurs) : on referme
        if (this.ouvert && event.relatedTarget && !this.element.contains(event.relatedTarget)) {
            this.fermer();
        }
    }
}

import { Controller } from '@hotwired/stimulus';
import {
    NIVEAU_MINIMAL,
    estimerEntropie,
    longueurEnCaracteres,
    niveauRobustesse,
} from '../lib/entropie_mot_de_passe.js';

/*
 * Aides à la saisie du mot de passe (formulaire d'inscription) :
 *   - bouton afficher / masquer les deux champs ;
 *   - indicateur de robustesse calculé avec LA MÊME formule d'entropie que le validateur PHP (assets/lib/entropie_mot_de_passe.js) ;
 *   - indicateur de correspondance entre le mot de passe et sa confirmation ;
 *   - état de chaque condition de la liste affichée avant la soumission.
 *
 * Amélioration progressive : aucune requête réseau, rien ne bloque l'envoi du formulaire ; sans JavaScript
 * le bloc d'outils reste masqué et le serveur reste seule autorité. Le mot de passe n'est ni stocké ni journalisé.
 */
export default class extends Controller {
    static targets = ['outils', 'bascule', 'jauge', 'forceTexte', 'correspondance', 'condition'];

    static values = { min: Number, max: Number };

    static LIBELLES = [
        'Robustesse : très faible.',
        'Robustesse : faible.',
        'Robustesse : suffisante (moyenne).',
        'Robustesse : forte.',
        'Robustesse : très forte.',
    ];

    connect() {
        this.champs = this.element.querySelectorAll('input[type="password"], input[data-mot-de-passe-visible]');
        this.principal = this.champs[0];
        this.confirmation = this.champs[1];
        this.dernierNiveau = null;
        this.dernierMessage = null;
        this.surSaisie = this.surSaisie.bind(this);

        if (!this.principal || !this.confirmation) {
            return;
        }
        this.champs.forEach((champ) => champ.addEventListener('input', this.surSaisie));
        // Les champs affichés en clair ne doivent pas finir dans l'instantané Turbo (ni survivre à l'envoi)
        this.masquer = this.masquer.bind(this);
        this.viderEtMasquer = this.viderEtMasquer.bind(this);
        document.addEventListener('turbo:before-cache', this.viderEtMasquer);
        this.formulaire = this.element.closest('form') || (this.element.tagName === 'FORM' ? this.element : null);
        this.formulaire?.addEventListener('submit', this.masquer);
        // Rendu initial après une soumission refusée : les champs mot de passe sont toujours vides côté serveur
        this.outilsTarget.hidden = false;
        this.surSaisie();
    }

    disconnect() {
        (this.champs || []).forEach((champ) => champ.removeEventListener('input', this.surSaisie));
        document.removeEventListener('turbo:before-cache', this.viderEtMasquer);
        this.formulaire?.removeEventListener('submit', this.masquer);
    }

    /** Remet les champs en type=password et le bouton à « non pressé » (les valeurs sont conservées). */
    masquer() {
        (this.champs || []).forEach((champ) => {
            champ.type = 'password';
            champ.removeAttribute('data-mot-de-passe-visible');
        });
        if (this.hasBasculeTarget) {
            this.basculeTarget.setAttribute('aria-pressed', 'false');
        }
    }

    /** Avant l'instantané Turbo : masquer puis vider, pour ne laisser aucun mot de passe dans le cache. */
    viderEtMasquer() {
        this.masquer();
        (this.champs || []).forEach((champ) => {
            champ.value = '';
        });
    }

    basculer() {
        const afficher = this.basculeTarget.getAttribute('aria-pressed') !== 'true';
        this.champs.forEach((champ) => {
            if (afficher) {
                champ.type = 'text';
                champ.setAttribute('data-mot-de-passe-visible', '');
            } else {
                champ.type = 'password';
                champ.removeAttribute('data-mot-de-passe-visible');
            }
        });
        this.basculeTarget.setAttribute('aria-pressed', afficher ? 'true' : 'false');
    }

    surSaisie() {
        const valeur = this.principal.value;
        const confirmation = this.confirmation.value;
        const longueur = longueurEnCaracteres(valeur);
        const niveau = valeur === '' ? 0 : niveauRobustesse(valeur);

        const longueurOk = longueur >= this.minValue && longueur <= this.maxValue;
        const robusteOk = valeur !== '' && niveau >= NIVEAU_MINIMAL;
        const correspondOk = confirmation !== '' && confirmation === valeur;

        this.jaugeTarget.dataset.niveau = String(valeur === '' ? 0 : niveau + 1);
        this.afficherForce(valeur === '' ? null : niveau);
        this.afficherCorrespondance(valeur, confirmation, correspondOk);
        this.marquer('longueur', longueurOk);
        this.marquer('robustesse', robusteOk);
        this.marquer('correspondance', correspondOk);
    }

    afficherForce(niveau) {
        // Le texte n'est réécrit que s'il change : évite de répéter l'annonce à chaque frappe.
        if (niveau === this.dernierNiveau) {
            return;
        }
        this.dernierNiveau = niveau;
        this.forceTexteTarget.textContent = niveau === null
            ? 'Robustesse : en attente de saisie.'
            : this.constructor.LIBELLES[niveau];
    }

    afficherCorrespondance(valeur, confirmation, correspond) {
        let message = '';
        let etat = '';
        if (confirmation !== '' && correspond) {
            message = 'Les deux mots de passe sont identiques.';
            etat = 'ok';
        } else if (confirmation !== '') {
            message = 'Les deux mots de passe sont différents.';
            etat = 'ko';
        }
        if (message === this.dernierMessage) {
            return;
        }
        this.dernierMessage = message;
        this.correspondanceTarget.textContent = message;
        this.correspondanceTarget.dataset.etat = etat;
    }

    marquer(nom, satisfaite) {
        this.conditionTargets.forEach((element) => {
            if (element.dataset.condition !== nom) {
                return;
            }
            element.dataset.etat = satisfaite ? 'ok' : 'ko';
            // Texte alternatif lisible (le glyphe CSS n'est pas lu de façon fiable)
            let etat = element.querySelector('.sr-only');
            if (!etat) {
                etat = document.createElement('span');
                etat.className = 'sr-only';
                element.append(etat);
            }
            etat.textContent = satisfaite ? ' (condition remplie)' : ' (condition non remplie)';
        });
    }
}

/* stimulusFetch: 'lazy' */

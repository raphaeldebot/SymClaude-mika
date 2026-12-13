import { Controller } from '@hotwired/stimulus';
import { arreter, jouer } from '../lib/flute_synth.js';

/*
 * Fait « jouer » l'instrument d'un produit au survol (souris) ou au focus (clavier).
 * Silencieux tant que le bouton son de l'en-tête n'est pas activé. Pas de lecture au toucher.
 */
export default class extends Controller {
    static values = { categorie: String, nom: String, id: String };

    connect() {
        this.survole = false;
        this.minuterie = null;
    }

    disconnect() {
        this.finir();
        if (this.survole) {
            arreter();
        }
    }

    entrer(event) {
        // pointerenter : uniquement la souris ; focusin : clavier (pas de pointerType).
        if (event.type === 'pointerenter' && event.pointerType !== 'mouse') {
            return;
        }
        if (this.survole) {
            return;
        }
        this.survole = true;
        const lecture = jouer({ categorie: this.categorieValue, nom: this.nomValue, id: this.idValue });
        if (!lecture) {
            return;
        }
        this.element.classList.add('joue');
        this.minuterie = window.setTimeout(() => this.finir(), lecture.duree * 1000);
    }

    sortir(event) {
        if (event.type === 'focusout' && event.relatedTarget && this.element.contains(event.relatedTarget)) {
            return;
        }
        if (event.type === 'pointerleave' && event.pointerType !== 'mouse') {
            return;
        }
        if (!this.survole) {
            return;
        }
        this.survole = false;
        arreter();
        this.finir();
    }

    finir() {
        window.clearTimeout(this.minuterie);
        this.element.classList.remove('joue');
    }
}

/* stimulusFetch: 'lazy' */

import { Controller } from '@hotwired/stimulus';
import { arreter, basculer, estActif, gammeMajeure, jouer, noteOff, noteOn, relacherTout } from '../lib/flute_synth.js';

/*
 * Panneau « Essayez l'instrument » : 8 notes (gamme majeure) jouables au clavier (rangée du milieu,
 * par position physique), à la souris et au toucher. Rien ne joue au chargement ; silencieux tant que
 * le son n'est pas activé (le panneau propose alors de l'activer).
 */
const CHAMPS_SAISIE = 'input, textarea, select, [contenteditable=""], [contenteditable="true"]';

export default class extends Controller {
    static values = { categorie: String, nom: String, id: String };
    static targets = ['pastille', 'nom', 'touche', 'aide', 'appel', 'melodie'];

    connect() {
        this.gamme = gammeMajeure(this.nomValue);
        this.tenues = new Map(); // clé de source ("k3", "p3", "c3") -> { index }
        this.minuteries = new Set();
        this.reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.parCode = new Map(this.pastilleTargets.map((b, i) => [b.dataset.code, i]));
        this.codesTenus = new Map(); // event.code -> clé de source

        this.majSon = this.majSon.bind(this);
        window.addEventListener('son:changement', this.majSon);

        this.noms();
        this.libellesClavier();
        this.majSon();
    }

    disconnect() {
        window.removeEventListener('son:changement', this.majSon);
        this.minuteries.forEach((m) => window.clearTimeout(m));
        this.minuteries.clear();
        if (this.melodieEnCours) {
            arreter();
        }
        window.clearTimeout(this.minuterieMelodie);
        this.toutRelacher();
        this.deconnecte = true;
    }

    /* ---------- Libellés ---------- */

    noms() {
        this.gamme.forEach((note, i) => {
            this.nomTargets[i].textContent = note.nom;
            this.majAria(i);
        });
    }

    async libellesClavier() {
        try {
            const carte = await navigator.keyboard?.getLayoutMap?.();
            if (!carte || this.deconnecte) {
                return;
            }
            this.pastilleTargets.forEach((b, i) => {
                const lettre = carte.get(b.dataset.code);
                if (lettre) {
                    this.toucheTargets[i].textContent = lettre.toUpperCase();
                }
                this.majAria(i);
            });
            // L aide garde ses éléments kbd : on n en met à jour que le texte, dans le même ordre.
            this.aideTarget.querySelectorAll("kbd").forEach((k, i) => {
                k.textContent = this.toucheTargets[i].textContent;
            });
        } catch {
            // API indisponible ou refusée : on garde l'équivalent AZERTY affiché par défaut.
        }
    }

    majAria(i) {
        this.pastilleTargets[i].setAttribute(
            'aria-label',
            `Jouer la note ${this.nomTargets[i].textContent}, touche ${this.toucheTargets[i].textContent}`,
        );
    }

    /* ---------- Son ---------- */

    activerSon() {
        if (!estActif()) {
            basculer(); // même effet que l'interrupteur de l'en-tête (qui se resynchronise via l'événement)
        }
    }

    majSon() {
        this.appelTarget.hidden = estActif();
        if (!estActif()) {
            this.toutRelacher();
            this.finMelodie();
        }
    }

    signaler() {
        this.appelTarget.hidden = false;
        this.appelTarget.classList.remove('attention');
        void this.appelTarget.offsetWidth; // relance l'animation
        this.appelTarget.classList.add('attention');
    }

    /* ---------- Jeu d'une note ---------- */

    jouerNote(source, index, octave = false) {
        const cle = `${source}${index}`;
        if (this.tenues.has(cle)) {
            return;
        }
        this.tenues.set(cle, { index });
        this.majVisuel(index);
        this.lueur(index);
        if (!estActif()) {
            this.signaler();
            return;
        }
        const frequence = this.gamme[index].frequence * (octave ? 2 : 1);
        const ok = noteOn(`${this.idValue}:${cle}`, frequence, {
            categorie: this.categorieValue,
            surCoupure: () => this.finir(cle),
        });
        if (!ok) {
            this.finir(cle);
        }
    }

    arreterNote(cle) {
        if (!this.tenues.has(cle)) {
            return;
        }
        try {
            noteOff(`${this.idValue}:${cle}`);
        } finally {
            this.finir(cle); // l'état visuel et la tenue sont libérés même si l'audio échoue
        }
    }

    finir(cle) {
        const tenue = this.tenues.get(cle);
        if (!tenue) {
            return;
        }
        this.tenues.delete(cle);
        this.majVisuel(tenue.index);
    }

    toutRelacher() {
        relacherTout();
        const indices = [...this.tenues.values()].map((t) => t.index);
        this.tenues.clear();
        this.codesTenus.clear();
        indices.forEach((i) => this.majVisuel(i));
    }

    majVisuel(index) {
        const allumee = [...this.tenues.values()].some((t) => t.index === index);
        const bouton = this.pastilleTargets[index];
        if (bouton) {
            bouton.classList.toggle('active', allumee);
        }
    }

    /** Petite note de musique qui s'élève (omise sous prefers-reduced-motion). */
    lueur(index) {
        if (this.reduit) {
            return;
        }
        const note = document.createElement('span');
        note.className = 'note-flottante';
        note.setAttribute('aria-hidden', 'true');
        note.textContent = index % 2 === 0 ? '♪' : '♫';
        this.pastilleTargets[index].append(note);
        const retirer = () => note.remove();
        note.addEventListener('animationend', retirer, { once: true });
        const m = window.setTimeout(() => {
            retirer();
            this.minuteries.delete(m);
        }, 1500);
        this.minuteries.add(m);
    }

    /* ---------- Clavier ---------- */

    toucheEnfoncee(event) {
        if (event.repeat || event.isComposing || event.ctrlKey || event.altKey || event.metaKey) {
            return;
        }
        const index = this.parCode.get(event.code);
        if (index === undefined) {
            return;
        }
        const cible = event.target;
        if (cible instanceof Element && (cible.closest(CHAMPS_SAISIE) || cible.isContentEditable)) {
            return;
        }
        // Critère WCAG 2.1.4 (raccourcis à une seule touche) : tant que le son est coupé, les touches ne jouent que
        // si le focus est dans le panneau ; le bouton son de l'en-tête sert de mécanisme de désactivation.
        if (!estActif() && !(cible instanceof Node && this.element.contains(cible))) {
            return;
        }
        event.preventDefault();
        if (this.codesTenus.has(event.code)) {
            return;
        }
        const cle = `k${index}`;
        this.codesTenus.set(event.code, cle);
        this.jouerNote('k', index, event.shiftKey);
    }

    toucheRelachee(event) {
        const cle = this.codesTenus.get(event.code);
        if (!cle) {
            return;
        }
        this.codesTenus.delete(event.code);
        this.arreterNote(cle);
    }

    /* ---------- Souris / toucher ---------- */

    appuyer(event) {
        if (event.button !== 0 || !event.isPrimary) {
            return;
        }
        // Libère la capture implicite du tactile pour pouvoir glisser d'une pastille à l'autre.
        if (event.target.hasPointerCapture?.(event.pointerId)) {
            event.target.releasePointerCapture(event.pointerId);
        }
        this.jouerNote('p', this.indiceDe(event), event.shiftKey);
    }

    entrer(event) {
        if (event.buttons !== 1) {
            return; // seulement quand un bouton / un doigt est déjà appuyé (glissando)
        }
        this.jouerNote('p', this.indiceDe(event), event.shiftKey);
    }

    relacherPointeur(event) {
        this.arreterNote(`p${this.indiceDe(event)}`);
    }

    /** Entrée / Espace sur une pastille focalisée : note brève (le clic de souris est déjà géré par pointerdown). */
    activer(event) {
        if (event.detail !== 0) {
            return;
        }
        const index = this.indiceDe(event);
        this.jouerNote('c', index);
        const m = window.setTimeout(() => {
            this.minuteries.delete(m);
            this.arreterNote(`c${index}`);
        }, 400);
        this.minuteries.add(m);
    }

    bloquer(event) {
        event.preventDefault();
    }

    indiceDe(event) {
        return Number(event.currentTarget.dataset.index);
    }

    /* ---------- Mélodie signature ---------- */

    /** Bouton à bascule (aria-pressed) : un second appui arrête la mélodie à tout moment. Jamais lancée automatiquement. */
    ecouterMelodie() {
        if (this.melodieEnCours) {
            arreter();
            this.finMelodie();
            return;
        }
        if (!estActif()) {
            this.signaler();
            return;
        }
        const lecture = jouer({ categorie: this.categorieValue, nom: this.nomValue, id: this.idValue, force: true });
        if (!lecture) {
            return;
        }
        this.tenues.clear();
        this.pastilleTargets.forEach((_, i) => this.majVisuel(i));
        this.melodieEnCours = true;
        this.melodieTarget.classList.add('en-cours');
        this.melodieTarget.setAttribute('aria-pressed', 'true');
        window.clearTimeout(this.minuterieMelodie);
        this.minuterieMelodie = window.setTimeout(() => this.finMelodie(), lecture.duree * 1000);
    }

    finMelodie() {
        window.clearTimeout(this.minuterieMelodie);
        this.melodieEnCours = false;
        if (this.hasMelodieTarget) {
            this.melodieTarget.classList.remove('en-cours');
            this.melodieTarget.setAttribute('aria-pressed', 'false');
        }
    }
}

/* stimulusFetch: 'lazy' */

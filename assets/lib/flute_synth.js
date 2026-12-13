/*
 * Synthèse sonore des flûtes (Web Audio API uniquement : aucun fichier audio, aucun réseau).
 * Module partagé (singleton) : état « son activé » mémorisé dans localStorage, un seul
 * instrument audible à la fois, phrase mélodique déterministe par produit.
 */
const CLE_STOCKAGE = 'sylphea-son-actif';
const GAIN_MAITRE = 0.25;

let actif = lireStockage();
let contexte = null;
let maitre = null;
let reverbe = null;
let bruit = null;
let voixCourante = null;
const notes = new Map(); // notes tenues : id -> voix (ordre d'insertion = ancienneté)
const MAX_VOIX = 4;
let reprisePosee = false;

function lireStockage() {
    try {
        return window.localStorage.getItem(CLE_STOCKAGE) === '1';
    } catch {
        return false;
    }
}

function ecrireStockage(valeur) {
    try {
        window.localStorage.setItem(CLE_STOCKAGE, valeur ? '1' : '0');
    } catch {
        // Stockage indisponible (navigation privée, etc.) : le choix ne sera pas mémorisé.
    }
}

function notifier() {
    window.dispatchEvent(new CustomEvent('son:changement', { detail: { actif } }));
}

/* ---------- Contexte audio ---------- */

function creerImpulsion(ctx, duree = 1.6) {
    const longueur = Math.floor(ctx.sampleRate * duree);
    const buffer = ctx.createBuffer(2, longueur, ctx.sampleRate);
    for (let c = 0; c < 2; c++) {
        const donnees = buffer.getChannelData(c);
        for (let i = 0; i < longueur; i++) {
            donnees[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / longueur, 2.6);
        }
    }
    return buffer;
}

function creerBruit(ctx) {
    const buffer = ctx.createBuffer(1, ctx.sampleRate * 2, ctx.sampleRate);
    const donnees = buffer.getChannelData(0);
    for (let i = 0; i < donnees.length; i++) {
        donnees[i] = Math.random() * 2 - 1;
    }
    return buffer;
}

/** Crée (ou reprend) l'AudioContext ; à appeler depuis un geste utilisateur. */
function assurerContexte() {
    const Contexte = window.AudioContext || window.webkitAudioContext;
    if (!Contexte) {
        return null;
    }
    if (!contexte) {
        contexte = new Contexte();
        maitre = contexte.createGain();
        maitre.gain.value = GAIN_MAITRE;
        maitre.connect(contexte.destination);
        reverbe = contexte.createConvolver();
        reverbe.buffer = creerImpulsion(contexte);
        reverbe.connect(maitre);
        bruit = creerBruit(contexte);
    }
    if (contexte.state === 'suspended') {
        contexte.resume().catch(() => {});
    }
    return contexte;
}

/** Si le son est mémorisé « activé », reprend le contexte au premier geste de la page. */
function poserRepriseAuGeste() {
    if (reprisePosee || !actif) {
        return;
    }
    reprisePosee = true;
    const reprendre = () => {
        document.removeEventListener('pointerdown', reprendre, true);
        document.removeEventListener('keydown', reprendre, true);
        reprisePosee = false;
        if (actif) {
            assurerContexte();
        }
    };
    document.addEventListener('pointerdown', reprendre, true);
    document.addEventListener('keydown', reprendre, true);
}

export function estActif() {
    return actif;
}

/** Bascule le son (appelé depuis un clic : autorisé à créer l'AudioContext). */
export function basculer() {
    actif = !actif;
    ecrireStockage(actif);
    if (actif) {
        assurerContexte();
    } else {
        arreter();
        relacherTout(0.1);
    }
    notifier();
    return actif;
}

export function initialiser() {
    poserRepriseAuGeste();
}

/* ---------- Théorie : registre, tonalité, phrase ---------- */

// Fréquence du « do » de référence selon le registre (Hz).
const REGISTRES = [
    [/sopranino/, 1046.5],
    [/soprano/, 523.25],
    [/alto/, 349.23],
    [/t[eé]nor/, 261.63],
    [/basse/, 196.0],
];
const REGISTRE_PAR_DEFAUT = 440.0;

// Demi-tons au-dessus du do.
const TONALITES = { do: 0, 'ré': 2, re: 2, mi: 4, fa: 5, sol: 7, la: 9, si: 11 };

// Gamme pentatonique majeure sur deux octaves (demi-tons depuis la tonique).
const PENTATONIQUE = [-5, -3, 0, 2, 4, 7, 9, 12, 14];

function normaliser(texte) {
    return String(texte || '').toLowerCase();
}

function frequenceDeBase(nom) {
    const n = normaliser(nom);
    let reference = REGISTRE_PAR_DEFAUT;
    for (const [motif, frequence] of REGISTRES) {
        if (motif.test(n)) {
            reference = frequence;
            break;
        }
    }
    const tonalite = n.match(/\ben\s+(do|r[eé]|mi|fa|sol|la|si)\b/);
    const demiTons = tonalite ? TONALITES[tonalite[1]] : 0;
    // Sans tonalité explicite, on garde le « do » du registre.
    return reference * Math.pow(2, demiTons / 12);
}

function graine(texte) {
    let h = 2166136261;
    for (let i = 0; i < texte.length; i++) {
        h ^= texte.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return h >>> 0;
}

function generateur(semence) {
    let a = semence;
    return () => {
        a = (a + 0x6d2b79f5) | 0;
        let t = Math.imul(a ^ (a >>> 15), 1 | a);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/** Phrase déterministe de 3 à 5 notes : [{ frequence, duree }], durée totale ~1,1 s. */
function composerPhrase(id, nom) {
    const aleatoire = generateur(graine(String(id)));
    const base = frequenceDeBase(nom);
    const nombre = 3 + Math.floor(aleatoire() * 3);
    const valeurs = [0.2, 0.26, 0.34];
    let indice = 2 + Math.floor(aleatoire() * 4);
    const notes = [];
    for (let i = 0; i < nombre; i++) {
        const pas = Math.floor(aleatoire() * 5) - 2; // -2..+2 degrés
        indice = Math.min(PENTATONIQUE.length - 1, Math.max(0, indice + (pas === 0 ? 1 : pas)));
        const dernier = i === nombre - 1;
        notes.push({
            frequence: base * Math.pow(2, PENTATONIQUE[indice] / 12),
            duree: dernier ? 0.5 : valeurs[Math.floor(aleatoire() * valeurs.length)],
        });
    }
    return notes;
}

/* ---------- Voix ---------- */

function profil(categorie) {
    if (categorie === 'ocarina') {
        // Rond, presque sinus, un peu de grave, peu de souffle.
        return { triangle: 0.05, harmonique: 0.04, grave: 0.18, souffle: 0.03, coupure: 2600, vibrato: 9 };
    }
    // Pipeau (et défaut) : plus brillant, plus de souffle.
    return { triangle: 0.2, harmonique: 0.12, grave: 0, souffle: 0.09, coupure: 5200, vibrato: 12 };
}

/**
 * Construit la chaîne audio d'une voix (oscillateurs, filtre, vibrato, souffle, réverbération).
 * Partagée par la phrase au survol et par les notes tenues. Les oscillateurs démarrent à t0 ;
 * l'enveloppe (env) et le souffle sont laissés à zéro : c'est à l'appelant de les piloter.
 */
function construireVoix(ctx, p, f0, t0) {
    const sortie = ctx.createGain();
    sortie.gain.value = 1;
    const env = ctx.createGain();
    env.gain.value = 0;
    const filtre = ctx.createBiquadFilter();
    filtre.type = 'lowpass';
    filtre.frequency.value = p.coupure;
    env.connect(filtre);
    filtre.connect(sortie);

    const humide = ctx.createGain();
    humide.gain.value = 0.45;
    sortie.connect(maitre);
    sortie.connect(humide);
    humide.connect(reverbe);

    const sources = [];
    const oscillateur = (type, ratio, niveau) => {
        const osc = ctx.createOscillator();
        osc.type = type;
        osc.frequency.value = f0 * ratio;
        const g = ctx.createGain();
        g.gain.value = niveau;
        osc.connect(g);
        g.connect(env);
        osc.start(t0);
        sources.push(osc);
        return { osc, ratio };
    };
    const oscs = [oscillateur('sine', 1, 0.8)];
    if (p.triangle) oscs.push(oscillateur('triangle', 1, p.triangle));
    if (p.harmonique) oscs.push(oscillateur('sine', 2, p.harmonique));
    if (p.grave) oscs.push(oscillateur('sine', 0.5, p.grave));

    // Vibrato : LFO ~5 Hz, profondeur en cents qui s'installe après ~150 ms.
    const lfo = ctx.createOscillator();
    lfo.frequency.value = 5.2;
    const profondeur = ctx.createGain();
    profondeur.gain.setValueAtTime(0, t0);
    profondeur.gain.setValueAtTime(0, t0 + 0.15);
    profondeur.gain.linearRampToValueAtTime(p.vibrato, t0 + 0.45);
    lfo.connect(profondeur);
    for (const { osc } of oscs) {
        profondeur.connect(osc.detune);
    }
    lfo.start(t0);
    sources.push(lfo);

    // Souffle : bruit filtré en bande, piloté par l'appelant.
    const bruitSrc = ctx.createBufferSource();
    bruitSrc.buffer = bruit;
    bruitSrc.loop = true;
    const bande = ctx.createBiquadFilter();
    bande.type = 'bandpass';
    bande.Q.value = 1.4;
    bande.frequency.value = Math.min(f0 * 2.5, 9000);
    const souffle = ctx.createGain();
    souffle.gain.value = 0;
    bruitSrc.connect(bande);
    bande.connect(souffle);
    souffle.connect(sortie);
    bruitSrc.start(t0);
    sources.push(bruitSrc);

    // ctx fait partie de la voix : relacher() en a besoin pour lire currentTime.
    return { ctx, sortie, humide, env, filtre, oscs, bande, souffle, sources };
}

/**
 * Joue la phrase du produit. Retourne { duree } (secondes) ou null si rien n'est joué.
 * Coupe d'abord l'instrument précédent.
 */
export function jouer({ categorie, nom, id, force = false }) {
    if (!actif) {
        return null;
    }
    // Pas de phrase au survol pendant qu'on joue des notes au clavier (sauf demande explicite).
    if (notes.size > 0 && !force) {
        return null;
    }
    const ctx = assurerContexte();
    if (!ctx || ctx.state !== 'running') {
        return null; // Pas encore de geste utilisateur : on reste silencieux.
    }
    arreter(0.08);
    relacherTout(0.08);

    const p = profil(normaliser(categorie));
    const phrase = composerPhrase(id, nom);
    const t0 = ctx.currentTime + 0.03;
    const f0 = phrase[0].frequence;

    const { sortie, humide, env, filtre, oscs, bande, souffle, sources } = construireVoix(ctx, p, f0, t0);

    let t = t0;
    phrase.forEach((note, i) => {
        const fin = t + note.duree;
        for (const { osc, ratio } of oscs) {
            if (i === 0) {
                osc.frequency.setValueAtTime(note.frequence * ratio, t);
            } else {
                osc.frequency.setValueAtTime(phrase[i - 1].frequence * ratio, t);
                osc.frequency.linearRampToValueAtTime(note.frequence * ratio, t + 0.03);
            }
        }
        bande.frequency.setValueAtTime(Math.min(note.frequence * 2.5, 9000), t);

        const pic = i === 0 ? 1 : 0.85;
        const attaque = i === 0 ? 0.075 : 0.04;
        env.gain.setValueAtTime(i === 0 ? 0 : 0.55, t);
        env.gain.linearRampToValueAtTime(pic, t + attaque);
        souffle.gain.setValueAtTime(0, t);
        souffle.gain.linearRampToValueAtTime(p.souffle * (i === 0 ? 1 : 0.6), t + 0.02);
        souffle.gain.exponentialRampToValueAtTime(0.0005, t + 0.18);
        if (i === phrase.length - 1) {
            env.gain.setValueAtTime(pic, fin - 0.3);
            env.gain.linearRampToValueAtTime(0, fin + 0.1);
        } else {
            env.gain.setValueAtTime(pic, fin - 0.05);
        }
        t = fin;
    });
    const total = t - t0;

    // Scintillement aigu « magique » sur la dernière note.
    const derniere = phrase[phrase.length - 1];
    const etincelle = ctx.createOscillator();
    etincelle.type = 'sine';
    etincelle.frequency.value = Math.min(derniere.frequence * 4, 7000);
    const gEtincelle = ctx.createGain();
    gEtincelle.gain.setValueAtTime(0, t - derniere.duree);
    gEtincelle.gain.linearRampToValueAtTime(0.05, t - derniere.duree + 0.05);
    gEtincelle.gain.exponentialRampToValueAtTime(0.0005, t + 0.5);
    etincelle.connect(gEtincelle);
    gEtincelle.connect(sortie);
    etincelle.start(t - derniere.duree);
    sources.push(etincelle);

    const arret = t + 0.15;
    for (const source of sources) {
        source.stop(arret + 0.6);
    }
    const voix = { ctx, sortie, humide, sources };
    sources[0].onended = () => {
        for (const noeud of [sortie, humide, env, filtre]) {
            noeud.disconnect();
        }
        if (voixCourante === voix) {
            voixCourante = null;
        }
    };
    voixCourante = voix;
    return { duree: total + 0.3 };
}

/** Coupe l'instrument en cours avec un court fondu (secondes). */
export function arreter(fondu = 0.15) {
    const voix = voixCourante;
    if (!voix) {
        return;
    }
    voixCourante = null;
    const { ctx, sortie, sources } = voix;
    const maintenant = ctx.currentTime;
    try {
        sortie.gain.cancelScheduledValues(maintenant);
        sortie.gain.setValueAtTime(sortie.gain.value, maintenant);
        sortie.gain.linearRampToValueAtTime(0, maintenant + fondu);
    } catch {
        // Automatisation refusée : l'arrêt des sources ci-dessous suffit.
    }
    arreterSources(sources, maintenant + fondu + 0.05);
}

/** Arrête chaque source séparément : une exception sur l'une n'empêche pas d'arrêter les autres. */
function arreterSources(sources, quand) {
    for (const source of sources) {
        try {
            source.stop(quand);
        } catch {
            // Source déjà arrêtée : rien à faire.
        }
    }
}

/* ---------- Notes tenues (jeu libre au clavier / à la souris) ---------- */

const NOMS_NOTES = ['do', 'do♯', 'ré', 'ré♯', 'mi', 'fa', 'fa♯', 'sol', 'sol♯', 'la', 'la♯', 'si'];
const GAMME_MAJEURE = [0, 2, 4, 5, 7, 9, 11, 12];

/** Nom français d'une fréquence (note la plus proche, tempérament égal, la = 440 Hz). */
function nomDeNote(frequence) {
    const midi = Math.round(69 + 12 * Math.log2(frequence / 440));
    return NOMS_NOTES[((midi % 12) + 12) % 12];
}

/** Gamme majeure d'une octave (8 notes) depuis la note de base de l'instrument : [{ frequence, nom }]. */
export function gammeMajeure(nom) {
    const base = frequenceDeBase(nom);
    return GAMME_MAJEURE.map((demiTons) => {
        const frequence = base * Math.pow(2, demiTons / 12);
        return { frequence, nom: nomDeNote(frequence) };
    });
}

/**
 * Démarre une note tenue jusqu'à noteOff(id). Attaque douce, vibrato et souffle d'attaque,
 * même timbre que la phrase. 4 voix au plus : la plus ancienne est coupée (surCoupure est alors appelé).
 * Retourne true si la note est lancée (ou déjà en cours).
 */
export function noteOn(id, frequence, { categorie = '', surCoupure = null } = {}) {
    if (!actif) {
        return false;
    }
    const ctx = assurerContexte();
    if (!ctx) {
        return false;
    }
    if (notes.has(id)) {
        return true;
    }
    arreter(0.05); // coupe la phrase éventuellement en cours

    while (notes.size >= MAX_VOIX) {
        const [ancien, voixAncienne] = notes.entries().next().value;
        relacher(ancien, 0.08);
        voixAncienne.surCoupure?.();
    }

    const p = profil(normaliser(categorie));
    const t0 = ctx.currentTime + 0.01;
    const voix = construireVoix(ctx, p, frequence, t0);
    voix.sortie.gain.value = 0.7; // marge pour la polyphonie
    voix.env.gain.setValueAtTime(0, t0);
    voix.env.gain.linearRampToValueAtTime(1, t0 + 0.07);
    voix.souffle.gain.setValueAtTime(0, t0);
    voix.souffle.gain.linearRampToValueAtTime(p.souffle * 1.3, t0 + 0.02);
    voix.souffle.gain.exponentialRampToValueAtTime(0.0005, t0 + 0.2);
    voix.surCoupure = surCoupure;
    voix.sources[0].onended = () => {
        for (const noeud of [voix.sortie, voix.humide, voix.env, voix.filtre]) {
            noeud.disconnect();
        }
    };
    notes.set(id, voix);
    return true;
}

function relacher(id, fondu) {
    const voix = notes.get(id);
    if (!voix) {
        return;
    }
    notes.delete(id);
    const { ctx, env, sources } = voix;
    const maintenant = ctx.currentTime;
    try {
        if (typeof env.gain.cancelAndHoldAtTime === 'function') {
            env.gain.cancelAndHoldAtTime(maintenant);
        } else {
            env.gain.cancelScheduledValues(maintenant);
            env.gain.setValueAtTime(env.gain.value, maintenant);
        }
        env.gain.linearRampToValueAtTime(0, maintenant + fondu);
    } catch {
        // Automatisation refusée : l'arrêt des sources ci-dessous suffit.
    }
    arreterSources(sources, maintenant + fondu + 0.05);
}

/** Relâche une note tenue (relâche douce). */
export function noteOff(id, fondu = 0.2) {
    relacher(id, fondu);
}

/** Relâche toutes les notes tenues. */
export function relacherTout(fondu = 0.15) {
    for (const id of [...notes.keys()]) {
        relacher(id, fondu);
    }
}

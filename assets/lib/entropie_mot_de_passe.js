/*
 * Estimation de l'entropie d'un mot de passe : réplique EXACTE de
 * Symfony\Component\Validator\Constraints\PasswordStrengthValidator::estimateStrength()
 * (Symfony 7.4), pour afficher dans le navigateur le même verdict que le serveur.
 *
 * Particularités à respecter (le serveur travaille sur des OCTETS UTF-8, pas sur des caractères) :
 *   - « é » vaut 2 octets distincts (0xC3 0xA9), un emoji 4 octets : chaque octet >= 128 compte dans le pool « autre » ;
 *   - le pool est la somme des classes présentes : minuscules 26, majuscules 26, chiffres 10,
 *     symboles ASCII imprimables 33 (espace compris), contrôles (< 32 et 127) 33, octets >= 128 : 128 ;
 *   - entropie = distincts * log2(pool) + (longueur - distincts) * log2(distincts), « distincts » = octets différents.
 *
 * Table de référence partagée avec le test PHP : tests/fixtures/mots-de-passe.json
 * (tests/Dto/RobustesseMotDePasseTest.php compare le validateur Symfony à cette table et
 * vérifie que ce module cite les mêmes pools et seuils). Le serveur reste seule autorité :
 * ce module n'a qu'un rôle d'aide à la saisie.
 */

/** Niveaux identiques aux constantes PasswordStrength::STRENGTH_*. */
export const NIVEAU_TRES_FAIBLE = 0;
export const NIVEAU_FAIBLE = 1;
export const NIVEAU_MOYEN = 2;
export const NIVEAU_FORT = 3;
export const NIVEAU_TRES_FORT = 4;

/** Niveau minimal exigé à l'inscription (PasswordStrength::STRENGTH_MEDIUM). */
export const NIVEAU_MINIMAL = NIVEAU_MOYEN;

/** Seuils d'entropie (bits) : >= 120 très fort, >= 100 fort, >= 80 moyen, >= 60 faible. */
export const SEUILS = [
    [120, NIVEAU_TRES_FORT],
    [100, NIVEAU_FORT],
    [80, NIVEAU_MOYEN],
    [60, NIVEAU_FAIBLE],
];

const encodeur = new TextEncoder();

/** log2 calculé comme PHP log($x, 2) = log($x) / log(2), pour coller aux seuils. */
function log2PHP(x) {
    return Math.log(x) / Math.log(2);
}

/** Entropie estimée en bits (0 pour une chaîne vide). */
export function estimerEntropie(motDePasse) {
    const octets = encodeur.encode(motDePasse);
    const longueur = octets.length;
    if (longueur === 0) {
        return 0;
    }

    const distincts = new Set(octets);
    let controle = 0, chiffre = 0, majuscule = 0, minuscule = 0, symbole = 0, autre = 0;
    for (const octet of distincts) {
        if (octet < 32 || octet === 127) {
            controle = 33;
        } else if (octet >= 48 && octet <= 57) {
            chiffre = 10;
        } else if (octet >= 65 && octet <= 90) {
            majuscule = 26;
        } else if (octet >= 97 && octet <= 122) {
            minuscule = 26;
        } else if (octet >= 128) {
            autre = 128;
        } else {
            symbole = 33;
        }
    }

    const pool = minuscule + majuscule + chiffre + symbole + controle + autre;
    const nbDistincts = distincts.size;

    return nbDistincts * log2PHP(pool) + (longueur - nbDistincts) * log2PHP(nbDistincts);
}

/** Niveau 0 à 4, équivalent de PasswordStrengthValidator::estimateStrength(). */
export function niveauRobustesse(motDePasse) {
    const entropie = estimerEntropie(motDePasse);
    for (const [seuil, niveau] of SEUILS) {
        if (entropie >= seuil) {
            return niveau;
        }
    }

    return NIVEAU_TRES_FAIBLE;
}

/** Nombre de caractères tel que le compte le validateur Length (points de code Unicode). */
export function longueurEnCaracteres(motDePasse) {
    return [...motDePasse].length;
}

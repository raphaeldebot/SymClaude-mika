/*
 * Retient les navigations Turbo (visites et préchargements au survol) tant qu'une requête
 * de composant Live est en cours.
 *
 * Pourquoi : le premier « Ajouter au panier » d'un visiteur crée la session PHP ; le cookie
 * de session n'arrive qu'avec la réponse de cette requête Live. Une navigation partie avant
 * (clic sur « Panier », préchargement au survol) ne porte donc aucun cookie et affiche un
 * panier vide, alors que le compteur passe ensuite à 1. Attendre la réponse règle la course.
 */
const DELAI_MAXIMAL_MS = 30000; // garde-fou : une requête bloquée ne fige jamais la navigation

const requetesEnCours = new Set();

document.addEventListener('live:connect', (event) => {
    event.detail.component.on('loading.state:started', (element, requete) => {
        // Les suggestions de recherche ne créent pas de session : elles ne retiennent jamais une navigation
        if (element.hasAttribute('data-sans-attente-navigation')) {
            return;
        }
        const suivi = requete.promise.catch(() => {}).finally(() => requetesEnCours.delete(suivi));
        requetesEnCours.add(suivi);
    });
});

document.addEventListener('turbo:before-fetch-request', (event) => {
    if (0 === requetesEnCours.size) {
        return;
    }

    event.preventDefault();
    const delai = new Promise((resolve) => setTimeout(resolve, DELAI_MAXIMAL_MS));
    Promise.race([Promise.allSettled([...requetesEnCours]), delai]).then(() => event.detail.resume());
});

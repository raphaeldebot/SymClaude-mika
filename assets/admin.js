// Entrée JavaScript du back-office EasyAdmin (ADR 0005, décision 4).
// Seul le double envoi CSRF est chargé : ni Stimulus, ni Turbo, ni les styles de la boutique.
import './controllers/csrf_protection_controller.js';

// Aperçu local de l'image choisie dans le formulaire d'un produit (lot 12) : URL.createObjectURL, aucun réseau.
// Aucun envoi n'a lieu ici : le fichier part avec le formulaire, validé côté serveur (type, poids, dimensions).
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('input[type="file"][name$="[imageFile][file]"]').forEach((champ) => {
        let adresse = null;
        let apercu = null;

        champ.addEventListener('change', () => {
            if (null !== adresse) {
                URL.revokeObjectURL(adresse);
                adresse = null;
            }

            const fichier = champ.files && champ.files[0];
            if (!fichier || !fichier.type.startsWith('image/')) {
                apercu?.remove();
                apercu = null;

                return;
            }

            adresse = URL.createObjectURL(fichier);
            if (null === apercu) {
                apercu = document.createElement('img');
                apercu.className = 'apercu-image-choisie';
                apercu.alt = 'Aperçu de l\'image choisie';
                (champ.closest('.ea-vich-image') ?? champ.parentElement).append(apercu);
            }
            apercu.src = adresse;
        });
    });
});

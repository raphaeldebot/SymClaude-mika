// Entrée JavaScript du back-office EasyAdmin (ADR 0005, décision 4).
// Seul le double envoi CSRF est chargé : ni Stimulus, ni Turbo, ni les styles de la boutique.
import './controllers/csrf_protection_controller.js';

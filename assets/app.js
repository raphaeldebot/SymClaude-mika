// Avant Stimulus : les écouteurs doivent exister avant la connexion des composants Live.
import './lib/attente_requetes_live.js';
import './stimulus_bootstrap.js';
/*
 * Point d'entrée JavaScript : chargé par la fonction Twig importmap() de base.html.twig.
 * Les feuilles de style sont découpées par rôle (jetons, base, composants, pages, animations).
 */
import './styles/jetons.css';
import './styles/base.css';
import './styles/composants.css';
import './styles/pages.css';
import './styles/animations.css';

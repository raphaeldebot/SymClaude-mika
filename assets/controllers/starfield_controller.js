import { Controller } from '@hotwired/stimulus';

/*
 * Champ d'étoiles scintillantes en canvas (fond décoratif, aucun accès réseau).
 * Avec prefers-reduced-motion : une seule image statique, sans boucle d'animation.
 */
export default class extends Controller {
    connect() {
        this.ctx = this.element.getContext('2d');
        if (!this.ctx) {
            return;
        }
        this.reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.onResize = () => { this.redimensionner(); this.dessiner(performance.now()); };
        this.onVisibilite = () => {
            if (document.hidden) {
                cancelAnimationFrame(this.frame);
            } else if (!this.reduit) {
                this.boucle();
            }
        };
        this.redimensionner();
        window.addEventListener('resize', this.onResize);
        document.addEventListener('visibilitychange', this.onVisibilite);
        if (this.reduit) {
            this.dessiner(0);
        } else {
            this.boucle();
        }
    }

    disconnect() {
        cancelAnimationFrame(this.frame);
        window.removeEventListener('resize', this.onResize);
        document.removeEventListener('visibilitychange', this.onVisibilite);
    }

    redimensionner() {
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        this.largeur = window.innerWidth;
        this.hauteur = window.innerHeight;
        this.element.width = this.largeur * dpr;
        this.element.height = this.hauteur * dpr;
        this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        const nombre = Math.min(110, Math.round((this.largeur * this.hauteur) / 14000));
        const couleurs = ['#ffffff', '#7df3ff', '#ff8cf6', '#ffd37a'];
        this.etoiles = Array.from({ length: nombre }, () => ({
            x: Math.random() * this.largeur,
            y: Math.random() * this.hauteur,
            r: Math.random() * 1.3 + 0.3,
            vitesse: Math.random() * 0.02 + 0.004,
            phase: Math.random() * Math.PI * 2,
            couleur: couleurs[Math.floor(Math.random() * couleurs.length)],
        }));
    }

    boucle() {
        cancelAnimationFrame(this.frame);
        const tick = (t) => {
            this.dessiner(t);
            this.frame = requestAnimationFrame(tick);
        };
        this.frame = requestAnimationFrame(tick);
    }

    dessiner(t) {
        const ctx = this.ctx;
        ctx.clearRect(0, 0, this.largeur, this.hauteur);
        for (const e of this.etoiles) {
            if (!this.reduit) {
                e.y -= e.vitesse * 16;
                if (e.y < -2) {
                    e.y = this.hauteur + 2;
                    e.x = Math.random() * this.largeur;
                }
            }
            ctx.globalAlpha = this.reduit ? 0.6 : 0.35 + 0.65 * Math.abs(Math.sin(t / 900 + e.phase));
            ctx.fillStyle = e.couleur;
            ctx.beginPath();
            ctx.arc(e.x, e.y, e.r, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.globalAlpha = 1;
    }
}

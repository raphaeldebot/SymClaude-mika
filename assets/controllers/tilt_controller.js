import { Controller } from '@hotwired/stimulus';

/*
 * Inclinaison 3D légère d'une carte au mouvement de la souris (purement décoratif).
 * Désactivé si l'utilisateur préfère réduire les animations ou n'a pas de pointeur fin.
 */
export default class extends Controller {
    connect() {
        this.actif = window.matchMedia('(hover: hover) and (pointer: fine)').matches
            && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!this.actif) {
            return;
        }
        this.onMove = this.onMove.bind(this);
        this.onLeave = this.onLeave.bind(this);
        this.element.addEventListener('pointermove', this.onMove);
        this.element.addEventListener('pointerleave', this.onLeave);
    }

    disconnect() {
        if (!this.actif) {
            return;
        }
        this.element.removeEventListener('pointermove', this.onMove);
        this.element.removeEventListener('pointerleave', this.onLeave);
        cancelAnimationFrame(this.frame);
    }

    onMove(event) {
        const rect = this.element.getBoundingClientRect();
        const x = (event.clientX - rect.left) / rect.width;
        const y = (event.clientY - rect.top) / rect.height;
        cancelAnimationFrame(this.frame);
        this.frame = requestAnimationFrame(() => {
            this.element.style.setProperty('--tilt-x', `${((0.5 - y) * 8).toFixed(2)}deg`);
            this.element.style.setProperty('--tilt-y', `${((x - 0.5) * 10).toFixed(2)}deg`);
            this.element.style.setProperty('--lueur-x', `${(x * 100).toFixed(1)}%`);
            this.element.style.setProperty('--lueur-y', `${(y * 100).toFixed(1)}%`);
        });
    }

    onLeave() {
        cancelAnimationFrame(this.frame);
        this.element.style.setProperty('--tilt-x', '0deg');
        this.element.style.setProperty('--tilt-y', '0deg');
    }
}

import { Controller } from '@hotwired/stimulus';

/*
 * Masque un message (alerte flash) à la demande, avec un court fondu.
 * Le message reste lisible tant que la personne ne l'a pas fermé : aucune disparition automatique.
 */
export default class extends Controller {
    dismiss() {
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduceMotion) {
            this.element.remove();

            return;
        }
        this.element.classList.add('is-leaving');
        this.element.addEventListener('transitionend', () => this.element.remove(), { once: true });
    }
}

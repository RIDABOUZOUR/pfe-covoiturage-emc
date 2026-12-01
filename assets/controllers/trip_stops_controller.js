import { Controller } from '@hotwired/stimulus';

/*
 * Ajoute et retire des étapes dans le formulaire de publication d'un trajet (US-08).
 * Le serveur revalide tout : 2 à 8 étapes, horaires croissants, ville unique, prix.
 */
export default class extends Controller {
    static targets = ['list', 'stop', 'legend', 'addButton'];
    static values = { prototype: String, index: Number, min: Number, max: Number };

    connect() {
        this.refresh();
    }

    add() {
        if (this.stopTargets.length >= this.maxValue) {
            return;
        }
        const html = this.prototypeValue.replace(/__name__/g, String(this.indexValue));
        this.indexValue++;
        this.listTarget.insertAdjacentHTML('beforeend', html);
        this.refresh();
    }

    remove(event) {
        if (this.stopTargets.length <= this.minValue) {
            return;
        }
        event.target.closest('[data-trip-stops-target="stop"]').remove();
        this.refresh();
    }

    refresh() {
        const count = this.stopTargets.length;
        this.legendTargets.forEach((legend, i) => {
            legend.textContent = i === 0 ? 'Départ' : (i === count - 1 ? 'Arrivée' : `Étape ${i}`);
        });
        this.stopTargets.forEach((stop) => {
            stop.querySelector('[data-action="trip-stops#remove"]').hidden = count <= this.minValue;
        });
        this.addButtonTarget.hidden = count >= this.maxValue;
    }
}

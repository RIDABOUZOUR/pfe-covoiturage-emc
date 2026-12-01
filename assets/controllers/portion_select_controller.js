import { Controller } from '@hotwired/stimulus';

/*
 * Fiche d'un trajet (US-14) : la descente ne propose que les étapes après la montée choisie.
 * Le serveur revérifie la portion ; sans JavaScript, il signale une portion inversée.
 */
export default class extends Controller {
    static targets = ['boarding', 'alighting'];

    update() {
        const from = Number(this.boardingTarget.value);
        let firstValid = null;

        for (const option of this.alightingTarget.options) {
            const valid = Number(option.value) > from;
            option.disabled = !valid;
            option.hidden = !valid;
            if (valid && firstValid === null) {
                firstValid = option;
            }
        }

        const selected = this.alightingTarget.selectedOptions[0];
        if ((!selected || selected.disabled) && firstValid) {
            firstValid.selected = true;
        }
    }
}

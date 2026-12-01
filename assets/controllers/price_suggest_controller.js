import { Controller } from '@hotwired/stimulus';

/*
 * Formulaire de trajet (US-28) : « Suggérer les prix » demande au serveur un prix par tronçon, d'après la distance
 * par la route. Une demande au clic seulement. Le serveur calcule tout (distance, formule, arrondi, format) ;
 * ce contrôleur remplit les prix vides et affiche la suggestion sous chaque prix, sans jamais écraser une saisie.
 */
export default class extends Controller {
    static targets = ['button', 'status'];
    static values = { url: String, token: String };

    async suggest() {
        const stops = this.stops();
        const cities = stops.map((stop) => stop.city?.value ?? '');
        if (cities.length < 2 || cities.some((id) => id === '')) {
            this.say('Choisissez toutes les villes d\'abord.', 'error');
            return;
        }

        this.buttonTarget.disabled = true;
        this.say('Calcul des distances en cours…', 'ok');
        try {
            const url = new URL(this.urlValue, window.location.origin);
            cities.forEach((id) => url.searchParams.append('villes[]', id));
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-CSRF-Token': this.tokenValue } });
            const data = await response.json();
            if (!response.ok) {
                this.say(data.message, 'error');
                return;
            }
            data.segments.forEach((segment, i) => this.apply(stops[i + 1], segment));
            // US-30 : des prix estimés à vol d'oiseau sont un avertissement, pas une erreur.
            this.say(data.message, data.complete ? 'ok' : (data.estimated ? 'warning' : 'error'));
        } catch {
            this.say('Le calcul d\'itinéraire ne répond pas. Saisissez les prix à la main.', 'error');
        } finally {
            this.buttonTarget.disabled = false;
        }
    }

    // Une ville change : les suggestions affichées ne valent plus.
    clear(event) {
        if (event.target instanceof HTMLSelectElement) {
            this.element.querySelectorAll('[data-price-hint]').forEach((hint) => { hint.textContent = ''; hint.hidden = true; });
        }
    }

    apply(stop, segment) {
        if (!stop?.price) {
            return;
        }
        if (segment && stop.price.value.trim() === '') {
            stop.price.value = segment.inputValue;
        }
        if (stop.hint) {
            stop.hint.textContent = segment ? segment.label : 'Pas de suggestion pour ce tronçon.';
            stop.hint.hidden = false;
        }
    }

    stops() {
        return [...this.element.querySelectorAll('[data-trip-stops-target="stop"]')].map((stop) => ({
            city: stop.querySelector('select[name$="[city]"]'),
            price: stop.querySelector('input[name$="[priceCents]"]'),
            hint: stop.querySelector('[data-price-hint]'),
        }));
    }

    say(message, level) {
        this.statusTarget.textContent = message;
        this.statusTarget.classList.toggle('is-error', level === 'error');
        this.statusTarget.classList.toggle('is-warning', level === 'warning');
    }
}

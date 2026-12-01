import { Controller } from '@hotwired/stimulus';

/*
 * Formulaire Ville du back-office (US-27) : « Localiser » demande au serveur la position de la ville saisie.
 * Une demande seulement au clic, jamais pendant la frappe (conditions de Nominatim). Le serveur décide de tout
 * (cache, limite, bornes du Maroc) ; ce contrôleur ne fait qu'afficher sa réponse. Les champs restent modifiables.
 */
export default class extends Controller {
    static targets = ['name', 'latitude', 'longitude', 'button', 'status'];
    static values = { url: String, token: String };

    async locate() {
        const name = this.nameTarget.value.trim();
        if (name === '') {
            this.say('Saisissez d\'abord le nom de la ville.', true);
            this.nameTarget.focus();
            return;
        }

        this.buttonTarget.disabled = true;
        this.say('Recherche en cours…', false);
        try {
            const url = new URL(this.urlValue, window.location.origin);
            url.searchParams.set('nom', name);
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-CSRF-Token': this.tokenValue } });
            const data = await response.json();
            if (response.ok && data.found) {
                this.latitudeTarget.value = data.latitude;
                this.longitudeTarget.value = data.longitude;
                this.say(`Trouvé : ${data.displayName}. Vérifiez la position puis enregistrez.`, false);
            } else {
                this.say(data.message, true);
            }
        } catch {
            this.say('Le service de localisation ne répond pas. Saisissez la position à la main.', true);
        } finally {
            this.buttonTarget.disabled = false;
        }
    }

    say(message, isError) {
        this.statusTarget.textContent = message;
        this.statusTarget.classList.toggle('text-danger', isError);
        this.statusTarget.classList.toggle('text-success', !isError);
    }
}

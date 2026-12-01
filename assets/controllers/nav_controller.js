import { Controller } from '@hotwired/stimulus';

/*
 * Menu principal sur petit écran : ouvre et ferme la navigation, tient aria-expanded à jour,
 * se ferme avec Échap ou un clic à l'extérieur. Sur grand écran, le CSS affiche toujours le menu.
 */
export default class extends Controller {
    static targets = ['button', 'menu'];

    connect() {
        this.closeOnOutsideClick = (event) => {
            if (this.isOpen() && !this.element.contains(event.target)) {
                this.close();
            }
        };
        this.closeOnEscape = (event) => {
            if (event.key === 'Escape' && this.isOpen()) {
                this.close();
                this.buttonTarget.focus();
            }
        };
        document.addEventListener('click', this.closeOnOutsideClick);
        document.addEventListener('keydown', this.closeOnEscape);
    }

    disconnect() {
        document.removeEventListener('click', this.closeOnOutsideClick);
        document.removeEventListener('keydown', this.closeOnEscape);
    }

    toggle() {
        this.isOpen() ? this.close() : this.open();
    }

    open() {
        this.menuTarget.classList.add('is-open');
        this.buttonTarget.setAttribute('aria-expanded', 'true');
    }

    close() {
        this.menuTarget.classList.remove('is-open');
        this.buttonTarget.setAttribute('aria-expanded', 'false');
    }

    isOpen() {
        return this.menuTarget.classList.contains('is-open');
    }
}

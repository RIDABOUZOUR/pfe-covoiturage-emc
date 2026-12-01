import { config } from '@hotwired/turbo';

/*
 * Remplace la boîte native window.confirm, utilisée par data-turbo-confirm, par le <dialog> du layout :
 * même comportement (Échap ou « Annuler » refuse), mais lisible et cohérent avec l'interface.
 * Sans <dialog> dans la page, on retombe sur window.confirm.
 */
config.forms.confirm = (message) => {
    const dialog = document.getElementById('confirm-dialog');
    if (!(dialog instanceof HTMLDialogElement)) {
        return Promise.resolve(window.confirm(message));
    }

    dialog.querySelector('#confirm-dialog-message').textContent = message;
    dialog.returnValue = '';
    dialog.showModal();
    dialog.querySelector('button[value="cancel"]').focus();

    return new Promise((resolve) => {
        dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirm'), { once: true });
    });
};

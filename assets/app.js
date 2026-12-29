import { config } from '@hotwired/turbo';
import './autocomplete.js';
import './stimulus_bootstrap.js';
import './styles/app.css';

config.forms.confirm = (message, form, submitter) => new Promise(resolve => {
    const dialog = document.getElementById('actionConfirm');
    const button = dialog.querySelector('[value="confirm"]');
    button.textContent = submitter?.textContent.trim() || 'Подтвердить';
    const danger = submitter?.matches('.btn-danger, .btn-outline-danger');
    button.className = danger ? 'btn btn-danger' : 'btn btn-primary';
    const method = form.querySelector('[data-payment-method]');
    if (method) {
        message += ' Способ оплаты — ' + method.selectedOptions[0].textContent + '.';
    }
    dialog.querySelector('p').textContent = message;
    dialog.returnValue = '';
    dialog.addEventListener('close', () => resolve(dialog.returnValue === 'confirm'), { once: true });
    dialog.showModal();
});

document.addEventListener('change', event => {
    if (event.target.matches('.confirm-action input[type="checkbox"]')) {
        event.target.form.querySelector('[type="submit"]').disabled = !event.target.checked;
    }
});

document.addEventListener('hidden.bs.modal', event => {
    if (event.target.matches('.shift-close-modal, .confirm-action')) {
        event.target.querySelector('form').reset();
        if (event.target.matches('.confirm-action')) {
            event.target.querySelector('[type="submit"]').disabled = true;
        }
    }
});

document.addEventListener('turbo:before-render', () => {
    document.querySelectorAll('.shift-close-modal, .confirm-action').forEach(element => {
        const modal = window.bootstrap.Modal.getInstance(element);
        modal?.hide();
        modal?.dispose();
    });
});

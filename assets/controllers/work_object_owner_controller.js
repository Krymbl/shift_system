import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    select() {
        const object = this.element.tomselect?.options[this.element.value];
        const client = this.element.form.querySelector('[name$="[clientId]"]').tomselect;
        if (!client) {
            return;
        }

        if (!object?.clientId) {
            if (!this.element.value && client.getValue() === this.previousOwner) {
                client.clear();
                this.previousOwner = null;
            }
            return;
        }

        if (client.getValue() && client.getValue() !== this.previousOwner) {
            return;
        }

        client.addOption({ value: object.clientId, text: object.clientName });
        client.setValue(object.clientId);
        this.previousOwner = object.clientId;
    }
}

import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['internal', 'price'];

    connect() {
        this.toggle();
    }

    toggle() {
        this.priceTarget.disabled = this.internalTarget.checked;
        this.priceTarget.required = !this.internalTarget.checked;
    }
}

import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        this.locationSelect = this.element.form.querySelector('[data-task-location]');
        this.price = this.element.form.querySelector('.client-price-input');
        this.onOrderChange = () => this.updatePrice();
        this.element.addEventListener('change', this.onOrderChange);
        this.onLocationChange = () => this.filterOrders();
        this.locationSelect.addEventListener('change', this.onLocationChange);
        this.filterOrders();
    }

    disconnect() {
        this.element.removeEventListener('change', this.onOrderChange);
        this.locationSelect.removeEventListener('change', this.onLocationChange);
    }

    filterOrders() {
        for (const option of this.element.options) {
            const unavailable = option.value !== '' && option.dataset.locationId !== this.locationSelect.value;
            option.hidden = unavailable;
            option.disabled = unavailable;
        }

        if (this.element.selectedOptions[0]?.disabled) {
            this.element.value = '';
        }
        this.updatePrice();
    }

    updatePrice() {
        this.price.disabled = !this.element.value;
        this.price.required = Boolean(this.element.value);
    }
}

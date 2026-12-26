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
        const locationId = this.locationSelect.value;
        const attribute = 'data-symfony--ux-autocomplete--autocomplete-url-value';
        const url = new URL(this.element.getAttribute(attribute), window.location.origin);
        const previousLocation = url.searchParams.get('locationId');
        if (this.element.value && (!locationId || (previousLocation !== null && previousLocation !== locationId))) {
            this.element.tomselect?.clear();
            this.element.value = '';
        }

        if (previousLocation !== locationId) {
            this.element.tomselect?.clearOptions();
        }
        url.searchParams.set('locationId', locationId);
        this.element.setAttribute(attribute, url.pathname + url.search);
        this.element.disabled = !locationId;
        this.updatePrice();
    }

    updatePrice() {
        this.price.disabled = !this.element.value;
        this.price.required = Boolean(this.element.value);
    }
}

import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['warning', 'name', 'confirmation'];

    connect() {
        this.select = this.element.querySelector('select');
        this.update();
    }

    update() {
        const shift = this.select.tomselect?.options[this.select.value] ?? this.select.selectedOptions[0]?.dataset;
        const mismatch = Boolean(this.select.value && shift?.positionId)
            && String(shift.positionId) !== this.element.dataset.positionId;

        this.confirmationTarget.checked = false;
        this.confirmationTarget.required = mismatch;
        this.confirmationTarget.disabled = !mismatch;
        this.warningTarget.hidden = !mismatch;
        this.nameTarget.textContent = mismatch ? shift.positionName : '';
    }
}

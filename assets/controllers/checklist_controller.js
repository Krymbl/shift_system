import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        if (!this.element.querySelector('[data-action="checklist#add"]')) {
            this.element.insertAdjacentHTML('beforeend',
                '<button type="button" data-action="checklist#add">Добавить пункт</button>'
            );
        }

        const rows = Array.from(this.element.querySelectorAll('[data-checklist-row]'));
        const position = row => Number(row.querySelector('[name$="[position]"]').value);
        rows.sort((a, b) => position(a) - position(b));
        const addButton = this.element.querySelector('[data-action="checklist#add"]');
        rows.forEach(row => addButton.before(row));
        this.updateRows();
        this.nextIndex = this.nextCollectionIndex(this.element, 'input[name$="[position]"]');
        this.form = this.element.closest('form');
        this.removed = this.form?.querySelector('[data-removed-checklist-items]');
        this.nextRemovedIndex = this.removed ? this.nextCollectionIndex(this.removed, 'input') : 0;
        this.service = this.form?.querySelector('[data-task-service]');
        this.onServiceChange = () => this.applyService();
        this.service?.addEventListener('change', this.onServiceChange);
    }

    nextCollectionIndex(collection, selector) {
        let next = 0;
        for (const input of collection.querySelectorAll(selector)) {
            const match = input.name.match(/\[(\d+)\](?:\[position\])?$/);
            if (match) {
                next = Math.max(next, Number(match[1]) + 1);
            }
        }
        return next;
    }

    disconnect() {
        this.service?.removeEventListener('change', this.onServiceChange);
    }

    add() {
        this.insertRow('');
        this.updateRows();
    }

    insertRow(text) {
        const html = this.element.dataset.prototype.replaceAll('__name__', String(this.nextIndex++));
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        template.content.querySelector('input[name$="[text]"]').value = text;
        this.element.querySelector('[data-action="checklist#add"]').before(template.content);
    }

    applyService() {
        const json = this.service.selectedOptions[0]?.dataset.taskDefaults;
        if (!json) {
            return;
        }

        const defaults = JSON.parse(json);
        for (const field of ['name', 'description', 'requiredPosition', 'employeePay', 'clientPrice']) {
            const input = this.form.querySelector(`[name$="[${field}]"]`);
            const value = defaults[field];
            if (value !== null && (field === 'employeePay' || field === 'clientPrice')) {
                const kopecks = String(value).padStart(3, '0');
                input.value = kopecks.slice(0, -2) + ',' + kopecks.slice(-2);
            } else {
                input.value = value ?? '';
            }
        }

        this.element.querySelectorAll('[data-checklist-row]').forEach(row => row.remove());
        defaults.items.forEach(text => this.insertRow(text));
        this.updateRows();
    }

    move(event) {
        const row = event.currentTarget.closest('[data-checklist-row]');
        const rows = Array.from(this.element.querySelectorAll('[data-checklist-row]'));
        const offset = Number(event.currentTarget.dataset.offset);
        const adjacent = rows[rows.indexOf(row) + offset];
        if (!adjacent) {
            return;
        }
        if (offset < 0) {
            adjacent.before(row);
        } else {
            adjacent.after(row);
        }
        this.updateRows();
    }

    remove(event) {
        const row = event.currentTarget.closest('[data-checklist-row]');
        const id = row.querySelector('input[name$="[id]"]')?.value;
        if (this.removed && id) {
            const template = document.createElement('template');
            template.innerHTML = this.removed.dataset.prototype.replaceAll('__name__', String(this.nextRemovedIndex++));
            template.content.querySelector('input').value = id;
            this.removed.append(template.content);
        }

        row.remove();
        this.updateRows();
    }

    updateRows() {
        const rows = this.element.querySelectorAll('[data-checklist-row]');

        rows.forEach((row, index) => {
            row.querySelector('[name$="[position]"]').value = index + 1;

            if (!row.querySelector('[data-action="checklist#remove"]')) {
                row.insertAdjacentHTML('beforeend',
                    '<button type="button" data-action="checklist#move" data-offset="-1" aria-label="Поднять пункт">↑</button>' +
                    '<button type="button" data-action="checklist#move" data-offset="1" aria-label="Опустить пункт">↓</button>' +
                    '<button type="button" data-action="checklist#remove">Удалить</button>'
                );
            }
            row.querySelector('[data-offset="-1"]').disabled = index === 0;
            row.querySelector('[data-offset="1"]').disabled = index === rows.length - 1;
        });
    }
}

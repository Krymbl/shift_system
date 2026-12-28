import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        if (!this.element.querySelector('[data-action="checklist#add"]')) {
            this.element.insertAdjacentHTML('beforeend',
                '<button class="btn btn-sm btn-outline-primary" type="button" data-action="checklist#add">Добавить пункт</button>'
            );
        }

        const rows = Array.from(this.element.querySelectorAll('[data-checklist-row]'));
        const position = row => Number(row.querySelector('[name$="[position]"]').value);
        rows.sort((a, b) => position(a) - position(b));
        const addButton = this.element.querySelector('[data-action="checklist#add"]');
        rows.forEach(row => addButton.before(row));
        this.updateRows();
        this.nextIndex = this.nextCollectionIndex(this.element, 'input[name$="[position]"]');
        this.form = this.element.closest('[data-line], form');
        this.removed = this.form?.querySelector('[data-removed-checklist-items]');
        this.nextRemovedIndex = this.removed ? this.nextCollectionIndex(this.removed, 'input') : 0;
        this.service = this.form?.querySelector('[data-task-service]');
        if (!this.service) {
            return;
        }

        this.warning = document.createElement('p');
        this.warning.className = 'alert alert-warning mt-2';
        this.warning.dataset.turboTemporary = '';
        this.warning.setAttribute('role', 'status');
        this.warning.hidden = true;
        this.clearButton = document.createElement('button');
        this.clearButton.className = 'btn btn-sm btn-outline-secondary mt-2';
        this.clearButton.dataset.turboTemporary = '';
        this.clearButton.type = 'button';
        this.clearButton.textContent = 'Очистить данные услуги';
        this.clearButton.hidden = true;
        this.clearButton.addEventListener('click', () => this.clearService());
        this.service.after(this.warning, this.clearButton);
        this.onServiceChange = () => this.loadService();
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
        this.pending?.abort();
        if (this.service) {
            this.setLoading(false);
        }
        this.warning?.remove();
        this.clearButton?.remove();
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

    setLoading(loading) {
        for (const fields of this.form.querySelectorAll('[data-service-fields]')) {
            fields.inert = loading;
        }
        this.service.setCustomValidity(loading ? 'Дождитесь загрузки услуги' : '');
    }

    async loadService() {
        this.pending?.abort();
        this.setLoading(Boolean(this.service.value));
        this.warning.hidden = true;
        this.clearButton.hidden = true;
        if (!this.service.value) {
            this.clearButton.hidden = false;
            return;
        }

        const url = this.service.dataset.serviceUrl.replace(/0$/, this.service.value);
        const request = new AbortController();
        this.pending = request;
        this.warning.textContent = 'Загрузка услуги…';
        this.warning.hidden = false;
        try {
            const response = await fetch(url, {
                signal: request.signal,
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (request.signal.aborted) {
                return;
            }
            if (!response.ok) {
                this.showServiceError(data?.error);
                return;
            }

            this.warning.hidden = true;
            this.applyService(data);
            this.setLoading(false);
        } catch {
            if (!request.signal.aborted) {
                this.showServiceError();
            }
        }
    }

    showServiceError(message) {
        const error = typeof message === 'string' && message.trim()
            ? message
            : 'Не удалось загрузить услугу. Выберите её заново';
        this.setLoading(false);
        this.service.setCustomValidity(error);
        this.warning.textContent = error;
        this.warning.hidden = false;
    }

    clearService() {
        if (!window.confirm('Очистить название, описание, длительность, суммы, должность и чек-лист задачи?')) {
            return;
        }
        this.applyService({ items: [] });
        this.clearButton.hidden = true;
    }

    setPosition(input, serviceData) {
        const { requiredPositionId, requiredPositionName, positionArchived } = serviceData;
        const select = input.tomselect;
        if (positionArchived) {
            this.warning.textContent = 'Должность услуги недоступна. Выберите другую или оставьте поле пустым';
            this.warning.hidden = false;
        }
        if (!requiredPositionId || positionArchived) {
            select?.clear();
            input.value = '';
            return;
        }

        const value = String(requiredPositionId);
        if (select) {
            select.addOption({ value, text: requiredPositionName });
            select.setValue(value);
        } else {
            input.add(new Option(requiredPositionName, value, false, true));
        }
    }

    formatAmount(value) {
        if (value == null) {
            return '';
        }

        const kopecks = String(value).padStart(3, '0');
        return kopecks.slice(0, -2) + ',' + kopecks.slice(-2);
    }

    applyService(serviceData) {
        const input = name => this.form.querySelector(`[name$="[${name}]"]`);
        input('name').value = serviceData.name ?? '';
        input('description').value = serviceData.description ?? '';
        const duration = serviceData.durationMinutes;
        input('hours').value = duration == null ? '' : Math.floor(duration / 60);
        input('minutes').value = duration == null ? '' : duration % 60;
        input('employeePay').value = this.formatAmount(serviceData.employeePay);
        input('clientPrice').value = this.formatAmount(serviceData.clientPrice);
        input('clientPrice').dispatchEvent(new Event('input', { bubbles: true }));
        this.setPosition(input('requiredPositionId'), serviceData);

        this.element.querySelectorAll('[data-checklist-row]').forEach(row => row.remove());
        serviceData.items.forEach(text => this.insertRow(text));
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
            row.querySelector('[data-checklist-number]').textContent = `${index + 1}.`;
            row.querySelector('[data-offset="-1"]').disabled = index === 0;
            row.querySelector('[data-offset="1"]').disabled = index === rows.length - 1;
        });
    }
}

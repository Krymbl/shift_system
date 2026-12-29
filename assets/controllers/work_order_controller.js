import { Controller } from '@hotwired/stimulus';

function money(kopecks) {
    return (kopecks / 100n).toLocaleString('ru-RU') + ',' + String(kopecks % 100n).padStart(2, '0') + ' ₽';
}

function parseAmount(value) {
    const parts = /^(\d+)(?:[.,](\d{1,2}))?$/.exec(value.trim());
    return parts ? BigInt(parts[1] + (parts[2] ?? '').padEnd(2, '0')) : null;
}

export default class extends Controller {
    connect() {
        this.unlock();
        for (const section of this.element.querySelectorAll('[data-collection]')) {
            const indices = Array.from(section.querySelectorAll('[data-line]'), row => Number(row.dataset.line));
            section.dataset.next = String(Math.max(-1, ...indices) + 1);
        }
        this.update();
    }

    add(event) {
        const section = event.currentTarget.closest('[data-collection]');
        const html = section.querySelector('template').innerHTML;
        section.querySelector('[data-lines]').insertAdjacentHTML('beforeend',
            html.replaceAll(section.dataset.collection, String(section.dataset.next++))
        );
        this.update();
    }

    remove(event) {
        event.currentTarget.closest('[data-line]').remove();
        this.update();
    }

    update() {
        this.element.querySelector('[data-empty]').hidden = true;
        let workSum = 0n;
        let productSum = 0n;
        this.works = [];
        this.products = [];
        for (const input of this.element.querySelectorAll('[name$="[clientPrice]"]')) {
            const amount = parseAmount(input.value);
            input.setCustomValidity(amount === null || amount > 10000000n ? 'Укажите цену от 0 до 100 000 рублей с точностью до копеек' : '');
            const name = input.closest('[data-line]').querySelector('[name$="[name]"]').value.trim();
            this.works.push([name || 'Работа без названия', amount]);
            workSum += amount ?? 0n;
        }

        const seen = new Set();
        for (const select of this.element.querySelectorAll('select[name$="[productId]"]')) {
            const row = select.closest('[data-line]');
            const quantity = row.querySelector('[name$="[quantity]"]');
            const choice = select.tomselect?.options[select.value] ?? select.selectedOptions[0]?.dataset;
            const duplicate = row.querySelector('[data-duplicate]');
            duplicate.hidden = !select.value || !seen.has(select.value);
            quantity.setCustomValidity(duplicate.hidden ? '' : duplicate.textContent);
            seen.add(select.value);

            const price = choice?.price;
            row.querySelector('[name$="[expectedPrice]"]').value = price ?? '';
            row.querySelector('[data-line-unit]').textContent = choice?.unit ?? '—';
            row.querySelector('[data-line-price]').textContent = price == null ? '—' : money(BigInt(price));
            const total = row.querySelector('[data-total]');
            total.textContent = '—';
            const value = quantity.value.trim().replace(',', '.');
            if (price == null || !/^\d{1,7}(?:\.\d{1,3})?$/.test(value) || Number(value) === 0) {
                if (duplicate.hidden) {
                    quantity.setCustomValidity(price == null ? 'Выберите товар' : 'Укажите положительное количество, до трёх знаков после запятой');
                }
                continue;
            }

            const [whole, fraction = ''] = value.split('.');
            const thousandths = BigInt(whole + fraction.padEnd(3, '0'));
            const kopecks = (BigInt(price) * thousandths + 500n) / 1000n;
            total.textContent = money(kopecks);
            productSum += kopecks;
            const name = select.selectedOptions[0].textContent;
            this.products.push([name + ' · ' + quantity.value + ' ' + choice.unit + ' × ' + money(BigInt(price)), kopecks]);
        }

        for (const [selector, value] of [['work-sum', workSum], ['product-sum', productSum], ['sum', workSum + productSum]]) {
            this.element.querySelectorAll('[data-' + selector + ']').forEach(node => node.textContent = money(value));
        }
    }

    preview() {
        this.update();
        if (!this.works.length && !this.products.length) {
            this.element.querySelector('[data-empty]').hidden = false;
            return;
        }
        if (!this.element.reportValidity()) {
            return;
        }

        const modal = this.element.querySelector('[data-preview]');
        const object = this.element.querySelector('[name$="[workObjectId]"]');
        modal.querySelector('[data-object]').textContent = object.value ? object.selectedOptions[0].textContent : '';
        const items = modal.querySelector('[data-items]');
        items.replaceChildren();
        for (const [label, rows] of [['Работы', this.works], ['Товары', this.products]]) {
            if (!rows.length) {
                continue;
            }
            const title = document.createElement('h3');
            title.className = 'h6 mt-3';
            title.textContent = label;
            items.append(title);
            for (const [description, amount] of rows) {
                const row = document.createElement('p');
                row.className = 'border-bottom pb-2 mb-2';
                row.textContent = description + ' — ' + (amount === null ? '—' : money(amount));
                items.append(row);
            }
        }
        modal.showModal();
    }

    closePreview() {
        this.element.querySelector('[data-preview]').close();
    }

    reveal(event) {
        const details = event.target.closest('details');
        if (details) {
            details.open = true;
        }
    }

    submit(event) {
        if (this.submitting) {
            event.preventDefault();
            return;
        }
        this.submitting = true;
    }

    unlock() {
        this.submitting = false;
    }
}

document.addEventListener('autocomplete:pre-connect', ({ detail, target }) => {
    const { options } = detail;
    if (!options.firstUrl) {
        return;
    }

    options.maxOptions = null;
    let pending;
    const error = document.createElement('p');
    error.className = 'text-danger small mt-1';
    error.setAttribute('role', 'alert');
    error.dataset.turboTemporary = '';
    error.hidden = true;
    target.after(error);

    options.onInitialize = function () {
        const resetSearch = () => {
            pending?.abort();
            error.hidden = true;
            this.clearPagination();
            this.clearOptions();
            this.refreshOptions(false);
        };
        this.control_input.addEventListener('input', resetSearch);
        this.on('destroy', () => {
            this.control_input.removeEventListener('input', resetSearch);
            pending?.abort();
            error.remove();
        });
    };

    options.load = async function (query, done) {
        if (target.tomselect !== this) {
            return;
        }
        pending?.abort();
        if (query !== this.inputValue()) {
            done([]);
            return;
        }

        const request = new AbortController();
        // Завершаем загрузку до начала следующей, чтобы старый ответ не очистил новый список.
        request.signal.addEventListener('abort', () => done([]), { once: true });
        pending = request;
        error.hidden = true;

        let results = [];
        try {
            const response = await fetch(this.getUrl(query), {
                signal: request.signal,
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (request.signal.aborted) {
                return;
            }
            if (!response.ok || !Array.isArray(data.results)) {
                throw new Error();
            }

            this.setNextUrl(query, data.next_page);
            results = data.results;
        } catch {
            if (!request.signal.aborted) {
                error.textContent = 'Не удалось загрузить список. Повторите поиск';
                error.hidden = false;
                this.clearPagination();
                this.clearOptions();
            }
        }
        if (pending === request && !request.signal.aborted) {
            pending = null;
            done(results);
        }
    };
});

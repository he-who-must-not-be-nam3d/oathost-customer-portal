const ROOT_SELECTOR = '[data-async-table-filter]';
const SEARCH_DEBOUNCE_MS = 350;

function initializeFilter(root) {
    const form = root.querySelector('[data-async-filter-form]');
    const results = root.querySelector('[data-async-filter-results]');
    const error = root.querySelector('[data-async-filter-error]');

    if (!form || !results) {
        return;
    }

    let debounceTimer = null;
    let requestController = null;
    let requestVersion = 0;

    function urlFromForm() {
        const url = new URL(form.action, window.location.href);

        url.search = '';

        form.querySelectorAll('[data-async-filter-field][name]').forEach((field) => {
            const value = field.value.trim();
            const defaultValue = field.dataset.defaultValue ?? '';

            if (value !== '' && value !== defaultValue) {
                url.searchParams.set(field.name, value);
            }
        });

        return url;
    }

    function syncForm(url) {
        form.querySelectorAll('[data-async-filter-field][name]').forEach((field) => {
            field.value = url.searchParams.get(field.name) ?? field.dataset.defaultValue ?? '';
        });
    }

    function setHistory(url, mode) {
        if (mode === 'none') {
            return;
        }

        window.history[mode === 'push' ? 'pushState' : 'replaceState'](window.history.state, '', url);
    }

    async function refresh(url, historyMode = 'replace', synchronize = false) {
        if (debounceTimer !== null) {
            window.clearTimeout(debounceTimer);
            debounceTimer = null;
        }

        requestController?.abort();
        requestController = new AbortController();
        const version = ++requestVersion;
        const overlay = results.querySelector('[data-async-filter-overlay]');

        if (synchronize) {
            syncForm(url);
        }

        if (overlay) {
            overlay.style.display = 'flex';
        }

        root.dataset.loading = 'true';
        results.setAttribute('aria-busy', 'true');

        if (error) {
            error.style.display = 'none';
        }

        try {
            const response = await window.fetch(url, {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: requestController.signal,
            });

            if (!response.ok) {
                throw new Error('The filtered table could not be refreshed.');
            }

            const payload = await response.json();

            if (version !== requestVersion) {
                return;
            }

            if (typeof payload.html !== 'string') {
                throw new Error('The filtered table response was invalid.');
            }

            results.innerHTML = payload.html;
            results.setAttribute('aria-busy', 'false');
            root.dataset.loading = 'false';
            setHistory(url, historyMode);
        } catch (requestError) {
            if (requestError.name === 'AbortError' || version !== requestVersion) {
                return;
            }

            if (overlay?.isConnected) {
                overlay.style.display = 'none';
            }

            results.setAttribute('aria-busy', 'false');
            root.dataset.loading = 'false';

            if (error) {
                error.style.display = 'block';
            }
        }
    }

    form.addEventListener('input', (event) => {
        if (!event.target.matches('input[data-async-filter-field]')) {
            return;
        }

        if (debounceTimer !== null) {
            window.clearTimeout(debounceTimer);
        }

        debounceTimer = window.setTimeout(() => {
            refresh(urlFromForm());
        }, SEARCH_DEBOUNCE_MS);
    });

    form.addEventListener('change', (event) => {
        if (event.target.matches('select[data-async-filter-field]')) {
            refresh(urlFromForm());
        }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        refresh(urlFromForm());
    });

    root.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || !event.target.closest('[data-async-filter-clear]')) {
            return;
        }

        form.querySelectorAll('[data-async-filter-field][name]').forEach((field) => {
            field.value = field.dataset.defaultValue ?? '';
        });

        refresh(urlFromForm());
    });

    results.addEventListener('click', (event) => {
        const anchor = event.target instanceof Element
            ? event.target.closest('nav[aria-label="Pagination"] a[href]')
            : null;

        if (!anchor) {
            return;
        }

        event.preventDefault();
        refresh(new URL(anchor.href), 'push', true);
    });

    window.addEventListener('popstate', () => {
        const url = new URL(window.location.href);
        refresh(url, 'none', true);
    });
}

document.querySelectorAll(ROOT_SELECTOR).forEach(initializeFilter);

/**
 * LAMBDA – vyhledávač lokalit s našeptávačem (M3).
 *
 * Debounce 300 ms, minimum 2 znaky, volání /api/geocode. Combobox ovládá
 * ArrowUp/Down, Enter a Esc; stav drží aria-expanded a aria-activedescendant.
 */

import { isAbortError, searchLocations } from './api.js';

const DEBOUNCE_MS = 300;
const MIN_CHARS = 2;

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== undefined && text !== null) {
        node.textContent = String(text);
    }

    return node;
}

function placeLabel(place) {
    const parts = [];
    if (typeof place?.country === 'string' && place.country.trim() !== '') {
        parts.push(place.country.trim());
    }
    if (typeof place?.admin1 === 'string' && place.admin1.trim() !== '') {
        parts.push(place.admin1.trim());
    }

    return parts.join(' · ');
}

/**
 * @param {{onSelect?: (place: object) => void}} [options]
 */
export function initSearch(options = {}) {
    const form = document.querySelector('[data-search-form]');
    const input = document.querySelector('[data-search-input]');
    const list = document.querySelector('[data-search-results]');
    const status = document.querySelector('[data-search-status]');
    if (!form || !input || !list || !status) {
        return;
    }

    let results = [];
    let activeIndex = -1;
    let timer = 0;
    let requestController = null;

    function setStatus(text, isError = false) {
        status.textContent = text;
        status.classList.toggle('is-error', isError);
    }

    function setExpanded(expanded) {
        input.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        list.hidden = !expanded;
        if (!expanded) {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function clearResults() {
        results = [];
        activeIndex = -1;
        list.replaceChildren();
        setExpanded(false);
        input.removeAttribute('aria-activedescendant');
    }

    function close(clearStatus = false) {
        clearResults();
        if (clearStatus) {
            setStatus('');
        }
    }

    function abortRequest() {
        if (requestController) {
            requestController.abort();
            requestController = null;
        }
        input.removeAttribute('aria-busy');
    }

    function setActive(index) {
        const options = Array.from(list.querySelectorAll('[role="option"]'));
        if (results.length === 0 || options.length === 0) {
            activeIndex = -1;
            input.removeAttribute('aria-activedescendant');
            return;
        }

        const bounded = index < 0 || index >= results.length
            ? (index < 0 ? results.length - 1 : 0)
            : index;
        activeIndex = bounded;

        options.forEach((option, optionIndex) => {
            const selected = optionIndex === bounded;
            option.setAttribute('aria-selected', selected ? 'true' : 'false');
            option.classList.toggle('is-active', selected);
        });

        const activeOption = options[bounded];
        input.setAttribute('aria-activedescendant', activeOption.id);
        activeOption.scrollIntoView({ block: 'nearest' });
    }

    function select(index) {
        const place = results[index];
        if (!place) {
            return;
        }

        if (typeof options.onSelect === 'function') {
            options.onSelect(place);
        }
    }

    function renderResults(places) {
        clearResults();
        results = places;

        if (places.length === 0) {
            setStatus('Žádná lokalita nenalezena. Zkuste jiný název.');
            return;
        }

        const fragment = document.createDocumentFragment();
        places.forEach((place, index) => {
            const name = typeof place?.name === 'string' && place.name.trim() !== ''
                ? place.name.trim()
                : 'Neznámá lokalita';
            const option = element('li', 'search-option');
            option.id = `search-result-${index}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.append(element('span', 'search-option-name', name));

            const meta = placeLabel(place);
            if (meta !== '') {
                option.append(element('span', 'search-option-meta', meta));
            }

            option.addEventListener('click', () => select(index));
            option.addEventListener('mousemove', () => setActive(index));

            fragment.append(option);
        });

        list.append(fragment);
        setExpanded(true);
        setStatus(`Nalezeno ${places.length} lokalit. Pomocí šipek vyberte.`);
    }

    function runSearch() {
        const query = input.value.trim();
        if (query.length < MIN_CHARS) {
            setStatus(query.length === 1 ? 'Zadejte alespoň 2 znaky.' : '');
            clearResults();
            return;
        }

        abortRequest();
        const controller = new AbortController();
        requestController = controller;
        input.setAttribute('aria-busy', 'true');
        setStatus('Hledám lokality…');

        searchLocations(query, { signal: controller.signal })
            .then((data) => {
                if (requestController !== controller) {
                    return;
                }
                const places = Array.isArray(data?.results) ? data.results : [];
                renderResults(places);
            })
            .catch((error) => {
                if (requestController !== controller || isAbortError(error)) {
                    return;
                }
                clearResults();
                setStatus(error?.message || 'Vyhledávání se nepodařilo. Zkuste to znovu.', true);
            })
            .finally(() => {
                if (requestController === controller) {
                    requestController = null;
                    input.removeAttribute('aria-busy');
                }
            });
    }

    input.addEventListener('input', () => {
        window.clearTimeout(timer);
        abortRequest();

        const query = input.value.trim();
        if (query.length < MIN_CHARS) {
            clearResults();
            setStatus(query.length === 1 ? 'Zadejte alespoň 2 znaky.' : '');
            return;
        }

        setStatus('');
        timer = window.setTimeout(runSearch, DEBOUNCE_MS);
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            if (results.length === 0) {
                return;
            }
            event.preventDefault();
            setActive(activeIndex + 1);
            return;
        }

        if (event.key === 'ArrowUp') {
            if (results.length === 0) {
                return;
            }
            event.preventDefault();
            setActive(activeIndex - 1);
            return;
        }

        if (event.key === 'Enter') {
            if (results.length > 0) {
                event.preventDefault();
                select(activeIndex >= 0 ? activeIndex : 0);
            }
            return;
        }

        if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close();
            return;
        }

        if (event.key === 'Tab') {
            close();
        }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        window.clearTimeout(timer);

        const query = input.value.trim();
        if (query.length < MIN_CHARS) {
            clearResults();
            setStatus('Zadejte alespoň 2 znaky.', true);
            input.focus();
            return;
        }

        if (results.length > 0) {
            select(activeIndex >= 0 ? activeIndex : 0);
            return;
        }

        runSearch();
    });

    form.addEventListener('focusout', (event) => {
        if (!form.contains(event.relatedTarget)) {
            close();
        }
    });

    document.addEventListener('pointerdown', (event) => {
        if (!form.contains(event.target)) {
            close();
        }
    });

    // Kliknutí na položku nesmí vzít fokus inputu dřív, než proběhne click.
    list.addEventListener('mousedown', (event) => event.preventDefault());
}

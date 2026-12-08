/**
 * LAMBDA – hledání v meteorologických výstrahách.
 *
 * Server už umí filtrovat přes ?q= (stránka funguje i bez JavaScriptu).
 * Tento modul filtruje karty okamžitě při psaní, aktualizuje stavový text
 * a přepíná prázdný stav včetně samolepky podle situace.
 */

function normalizeText(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

function matches(card, query) {
    const terms = normalizeText(query).split(' ').filter(Boolean);
    if (terms.length === 0) {
        return true;
    }

    const haystack = normalizeText(card.dataset.search ?? '');
    return terms.every((term) => haystack.includes(term));
}

function alertWord(count) {
    if (count === 1) {
        return 'výstraha';
    }
    if (count >= 2 && count <= 4) {
        return 'výstrahy';
    }
    return 'výstrah';
}

export function initAlerts(root) {
    const form = document.querySelector('[data-alerts-search-form]');
    const input = document.querySelector('[data-alerts-search-input]');
    const status = document.querySelector('[data-alerts-status]');
    const empty = root.querySelector('[data-alerts-empty]');
    const emptyText = root.querySelector('[data-alerts-empty-text]');
    const emptySticker = root.querySelector('[data-alerts-empty-sticker]');
    const cards = Array.from(root.querySelectorAll('[data-alert-card]'));

    if (!form || !input || cards.length === 0) {
        return;
    }

    const total = cards.length;
    const stickerEmpty = empty?.dataset.stickerEmpty ?? '';
    const stickerSearch = empty?.dataset.stickerSearch ?? '';

    function updateUrl(query) {
        if (!window.history?.replaceState) {
            return;
        }

        const url = new URL(window.location.href);
        if (query === '') {
            url.searchParams.delete('q');
        } else {
            url.searchParams.set('q', query);
        }
        window.history.replaceState(null, '', url.toString());
    }

    function apply() {
        const query = input.value.trim();
        let visible = 0;

        cards.forEach((card) => {
            const show = matches(card, query);
            card.hidden = !show;
            if (show) {
                visible += 1;
            }
        });

        if (status) {
            if (query === '') {
                status.textContent = `Zobrazeny všechny výstrahy (${total}).`;
            } else if (visible === 0) {
                status.textContent = `Pro „${query}“ nebyla nalezena žádná výstraha.`;
            } else {
                status.textContent = `Nalezeno ${visible} z ${total} ${alertWord(total)} pro „${query}“.`;
            }
        }

        if (empty && emptyText) {
            const showEmpty = visible === 0;
            empty.hidden = !showEmpty;
            emptyText.textContent = query === ''
                ? 'Žádné aktivní výstrahy.'
                : `Pro „${query}“ nebyla nalezena žádná výstraha.`;

            if (emptySticker && stickerSearch !== '' && stickerEmpty !== '') {
                emptySticker.src = query === '' ? stickerEmpty : stickerSearch;
            }
        }
    }

    input.addEventListener('input', () => {
        apply();
        updateUrl(input.value.trim());
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        apply();
        updateUrl(input.value.trim());
    });

    // Po načtení s ?q= je stav vykreslený serverem; klient jen srovná prázdný stav.
    apply();
}

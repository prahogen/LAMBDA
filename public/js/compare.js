/**
 * LAMBDA – stránka Porovnání (M6).
 *
 * Načte /api/compare, vykreslí hodinové porovnání Open-Meteo vs. MET Norway
 * a propojí ho se stejným vyhledávačem lokalit jako dashboard.
 */

import { appUrl, fetchJson, isAbortError } from './api.js';
import { initSearch } from './search.js';
import { normalizeLocation } from './dashboard.js';

const COMPARE_MAX_HOURS = 48;

function formatCzNumber(value, decimals = 1) {
    return Number(value).toLocaleString('cs-CZ', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    });
}

function formatTemperature(value) {
    return value === null ? '—' : formatCzNumber(value, 1) + ' °C';
}

function formatPrecipitation(value) {
    return value === null ? '—' : formatCzNumber(value, 1) + ' mm';
}

function formatDiff(value) {
    if (value === null) {
        return '—';
    }

    return (value > 0 ? '+' : '') + formatCzNumber(value, 1) + ' °C';
}

function locationFromDataset(root) {
    return normalizeLocation({
        lat: root.dataset.lat,
        lon: root.dataset.lon,
        name: root.dataset.name,
        country: root.dataset.country,
        admin1: root.dataset.admin1,
    });
}

function rootState(root, state) {
    root.dataset.state = state;
}

function showError(root, message) {
    const errorCard = root.querySelector('[data-compare-error]');
    const messageNode = root.querySelector('[data-compare-error-message]');
    if (errorCard) {
        errorCard.hidden = false;
    }
    if (messageNode && message) {
        messageNode.textContent = message;
    }
    rootState(root, 'error');
}

function showSourceNotice(root, message) {
    const notice = root.querySelector('[data-compare-source-error]');
    const messageNode = root.querySelector('[data-compare-source-error-message]');
    if (!notice || !messageNode) {
        return;
    }

    if (message) {
        messageNode.textContent = message;
        notice.hidden = false;
    } else {
        notice.hidden = true;
    }
}

function renderTable(root, data) {
    const tbody = root.querySelector('[data-compare-rows]');
    const skeleton = root.querySelector('.compare-skeleton-row');
    const tableWrap = root.querySelector('.compare-wrap');
    const status = root.querySelector('[data-compare-status]');
    const empty = root.querySelector('[data-compare-empty]');
    const cacheBadge = root.querySelector('[data-compare-cache]');

    if (!tbody) {
        return;
    }

    const hours = Array.isArray(data?.hours) ? data.hours : [];
    const sources = data?.sources || {};
    const errors = Array.isArray(data?.errors) ? data.errors : [];

    const anyCached = Object.values(sources).some((source) => source?.cached === true);
    if (cacheBadge) {
        cacheBadge.hidden = !anyCached;
    }

    // Chybový notice pro jednotlivé zdroje (appka nespadne, data z druhého zdroje zůstanou).
    const failed = errors.map((error) => {
        const label = error.source === 'met-no' ? 'MET Norway' : 'Open-Meteo';
        return `${label}: ${error.message}`;
    });
    showSourceNotice(root, failed.length > 0 ? failed.join(' · ') : null);

    if (status) {
        status.textContent = hours.length > 0
            ? 'Porovnání je aktuální.'
            : 'Pro tuto lokalitu nejsou k dispozici hodinová data.';
    }

    if (empty) {
        empty.hidden = hours.length > 0;
    }
    if (tableWrap) {
        tableWrap.hidden = hours.length === 0;
    }

    tbody.replaceChildren();

    const fragment = document.createDocumentFragment();
    const now = new Date();

    hours.slice(0, COMPARE_MAX_HOURS).forEach((hour) => {
        const tr = document.createElement('tr');
        const timeLabel = hour.time ? String(hour.time).slice(11, 16) : '—';

        const omTemp = hour.openMeteo?.temperature ?? null;
        const metTemp = hour.metNo?.temperature ?? null;
        const diff = hour.diffC ?? null;
        const warn = diff !== null && Math.abs(diff) > 2;

        const omCell = document.createElement('td');
        omCell.textContent = formatTemperature(omTemp);
        if (warn) {
            omCell.classList.add('compare-cell--warn');
        }

        const metCell = document.createElement('td');
        metCell.textContent = formatTemperature(metTemp);
        if (warn) {
            metCell.classList.add('compare-cell--warn');
        }

        const diffCell = document.createElement('td');
        diffCell.className = 'compare-diff';
        diffCell.textContent = formatDiff(diff);
        if (warn) {
            diffCell.classList.add('compare-cell--warn');
        }

        tr.append(
            document.createElement('td'),
            omCell,
            metCell,
            diffCell,
            document.createElement('td'),
            document.createElement('td')
        );

        tr.children[0].className = 'compare-time';
        tr.children[0].textContent = timeLabel;
        tr.children[4].textContent = formatPrecipitation(hour.openMeteo?.precipitation ?? null);
        tr.children[5].textContent = formatPrecipitation(hour.metNo?.precipitation ?? null);

        if (hour.time && new Date(hour.time + ':00Z') <= now) {
            tr.classList.add('compare-row--past');
        }

        fragment.append(tr);
    });

    tbody.append(fragment);
    rootState(root, 'ready');
}

function loadCompare(root, location) {
    const status = root.querySelector('[data-compare-status]');
    if (status) {
        status.textContent = 'Načítám porovnání…';
    }
    rootState(root, 'loading');

    const sourceError = root.querySelector('[data-compare-source-error]');
    if (sourceError) {
        sourceError.hidden = true;
    }

    fetchJson('/api/compare', {
        lat: location.lat.toFixed(4),
        lon: location.lon.toFixed(4),
    })
        .then((data) => {
            renderTable(root, data);
        })
        .catch((error) => {
            if (isAbortError(error)) {
                return;
            }

            showError(root, error?.message || 'Porovnání se nepodařilo načíst. Zkuste to prosím znovu.');
        });
}

/**
 * Inicializace stránky porovnání. Volá se z app.js podle data-page="compare".
 *
 * @param {HTMLElement} root Element [data-compare].
 */
export function initCompare(root) {
    if (!root) {
        return;
    }

    const location = locationFromDataset(root);
    if (!location) {
        showError(root, 'Chybí platné souřadnice lokality.');
        return;
    }

    const retry = root.querySelector('[data-compare-retry]');
    if (retry) {
        retry.addEventListener('click', () => loadCompare(root, location));
    }

    initSearch({
        onSelect(place) {
            const selected = normalizeLocation(place);
            if (!selected) {
                return;
            }

            root.dataset.lat = String(selected.lat);
            root.dataset.lon = String(selected.lon);
            root.dataset.name = selected.name;
            root.dataset.country = selected.country || '';
            root.dataset.admin1 = selected.admin1 || '';
            loadCompare(root, selected);
        },
    });

    loadCompare(root, location);
}

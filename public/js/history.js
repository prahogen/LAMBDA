/**
 * LAMBDA – stránka historie (M4).
 *
 * Vyhledá lokalitu, stáhne uložené předpovědi z /api/history a vykreslí
 * graf a tabulku záznamů.
 */

import { initSearch } from './search.js';
import { normalizeLocation } from './dashboard.js';
import { fetchJson } from './api.js';
import { renderWeatherChart } from './charts.js';
import {
    formatDateShort,
    formatTime,
    formatTemperature,
    formatPrecipitation,
    formatWind,
} from './format.js';

function dbDateTime(date) {
    const pad = (value) => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
}

function rangeBounds(range) {
    const now = new Date();
    const from = new Date(now);
    if (range === '24h') {
        from.setHours(from.getHours() - 24);
    } else if (range === '7d') {
        from.setDate(from.getDate() - 7);
    } else {
        from.setDate(from.getDate() - 14);
    }
    return { from: dbDateTime(from), to: dbDateTime(now) };
}

/**
 * @param {HTMLElement} root Element [data-history].
 */
export function initHistory(root) {
    if (!root) {
        return;
    }

    const prompt = root.querySelector('[data-history-prompt]');
    const chartCard = root.querySelector('[data-history-card]');
    const tableCard = root.querySelector('[data-history-table-card]');
    const tableBody = root.querySelector('[data-history-rows]');
    const emptyState = root.querySelector('[data-history-empty]');
    const canvas = root.querySelector('#history-chart');
    const rangeGroup = root.querySelector('.chart-range');

    let location = null;
    let range = '24h';

    function showSelectionState(selected) {
        if (prompt) {
            prompt.hidden = selected;
        }
        if (chartCard) {
            chartCard.hidden = !selected;
        }
        if (tableCard) {
            tableCard.hidden = !selected;
        }
    }

    function renderRecords(records) {
        if (tableBody) {
            tableBody.replaceChildren();
        }
        if (emptyState) {
            emptyState.hidden = records.length > 0;
        }

        const series = [
            { label: 'Teplota', unit: '°C', color: 'var(--color-accent)', data: [] },
            { label: 'Srážky', unit: 'mm', color: 'var(--color-success)', data: [] },
        ];

        for (const record of records) {
            const time = String(record.target_time ?? '');
            series[0].data.push({ t: time, value: record.temperature });
            series[1].data.push({ t: time, value: record.precipitation });

            const row = document.createElement('tr');
            const cells = [
                `${formatDateShort(record.target_time)} ${formatTime(record.target_time)}`,
                formatTemperature(record.temperature),
                formatPrecipitation(record.precipitation),
                formatWind(record.wind_speed, record.wind_direction),
                record.source === null || record.source === undefined ? '—' : String(record.source),
            ];
            for (const text of cells) {
                const cell = document.createElement('td');
                cell.textContent = text;
                row.append(cell);
            }
            tableBody.append(row);
        }

        if (canvas) {
            renderWeatherChart(canvas, series, { range, height: 260 });
        }
    }

    async function load() {
        showSelectionState(location !== null);
        if (!location) {
            renderRecords([]);
            return;
        }

        const { from, to } = rangeBounds(range);
        try {
            const response = await fetchJson('/api/history', {
                lat: location.lat,
                lon: location.lon,
                from,
                to,
                limit: '500',
            });
            const records = Array.isArray(response) ? response : [];
            renderRecords(records);
        } catch (error) {
            renderRecords([]);
        }
    }

    function setActiveRangeButton(value) {
        if (!rangeGroup) {
            return;
        }
        const button = rangeGroup.querySelector(`[data-range="${value}"]`);
        rangeGroup.querySelectorAll('.chart-range-button').forEach((button) => {
            button.classList.remove('is-active');
        });
        if (button) {
            button.classList.add('is-active');
        }
    }

    initSearch({
        onSelect(place) {
            const selected = normalizeLocation(place);
            if (!selected) {
                return;
            }
            location = selected;
            range = '24h';
            setActiveRangeButton('24h');
            load();
        },
    });

    if (rangeGroup) {
        rangeGroup.addEventListener('click', (event) => {
            const button = event.target.closest('[data-range]');
            if (!button || button.classList.contains('is-active')) {
                return;
            }
            range = button.dataset.range ?? '24h';
            setActiveRangeButton(range);
            load();
        });
    }

    load();
}

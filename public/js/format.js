/**
 * LAMBDA – formátování čísel, časů a českých názvů (M3).
 *
 * Časy z Open-Meteo jsou lokální pro danou lokalitu a nemají timezone offset
 * (např. 2026-12-06T14:30). Proto je parsujeme jako řetězec a nepřevádíme
 * přes Date, aby se nezobrazily v časovém pásmu prohlížeče.
 */

const DASH = '—';

const NUMBER_FORMATTERS = new Map();

function numberFormatter(decimals) {
    if (!NUMBER_FORMATTERS.has(decimals)) {
        NUMBER_FORMATTERS.set(decimals, new Intl.NumberFormat('cs-CZ', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        }));
    }

    return NUMBER_FORMATTERS.get(decimals);
}

function pad2(value) {
    return String(value).padStart(2, '0');
}

export function formatNumber(value, decimals = 0) {
    const numeric = Number(value);
    if (value === null || value === undefined || !Number.isFinite(numeric)) {
        return DASH;
    }

    const formatted = numberFormatter(decimals).format(numeric);

    // Intl umí u malých záporných čísel vrátit „-0“; v UI chceme „0“.
    return /^-0(?:[.,]0+)?$/.test(formatted) ? formatted.replace('-', '') : formatted;
}

/**
 * Teplota bez jednotky, výchozně zaokrouhlená na celé číslo.
 */
export function formatTemperature(value, decimals = 0) {
    return formatNumber(value, decimals);
}

export function formatHumidity(value) {
    return value === null || value === undefined ? DASH : `${formatNumber(value, 0)} %`;
}

export function formatProbability(value) {
    return value === null || value === undefined ? DASH : `${formatNumber(value, 0)} %`;
}

export function formatPrecipitation(value) {
    if (value === null || value === undefined) {
        return DASH;
    }

    return `${formatNumber(value, 1)} mm`;
}

export function formatPressure(value) {
    return value === null || value === undefined ? DASH : `${formatNumber(value, 0)} hPa`;
}

export function formatWindSpeed(value) {
    return value === null || value === undefined ? DASH : `${formatNumber(value, 0)} km/h`;
}

const SHORT_DIRECTIONS = ['S', 'SV', 'V', 'JV', 'J', 'JZ', 'Z', 'SZ'];
const LONG_DIRECTIONS = [
    'severní',
    'severovýchodní',
    'východní',
    'jihovýchodní',
    'jižní',
    'jihozápadní',
    'západní',
    'severozápadní',
];

function directionIndex(value) {
    const numeric = Number(value);
    if (value === null || value === undefined || !Number.isFinite(numeric)) {
        return -1;
    }

    return Math.round((((numeric % 360) + 360) % 360) / 45) % 8;
}

export function formatWindDirection(value) {
    const index = directionIndex(value);

    return index === -1 ? '' : SHORT_DIRECTIONS[index];
}

export function formatWindDirectionLong(value) {
    const index = directionIndex(value);

    return index === -1 ? '' : LONG_DIRECTIONS[index];
}

export function formatWind(speed, direction) {
    const speedText = formatWindSpeed(speed);
    const directionText = formatWindDirection(direction);

    return directionText === '' ? speedText : `${speedText} ${directionText}`;
}

/**
 * Rozparsuje lokální čas z API bez převodu do časového pásma prohlížeče.
 *
 * @param {string|null|undefined} value
 * @returns {{year: number, month: number, day: number, hour: number|null, minute: number|null}|null}
 */
export function parseLocalParts(value) {
    if (typeof value !== 'string') {
        return null;
    }

    const match = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/.exec(value);
    if (!match) {
        return null;
    }

    return {
        year: Number(match[1]),
        month: Number(match[2]),
        day: Number(match[3]),
        hour: match[4] === undefined ? null : Number(match[4]),
        minute: match[5] === undefined ? null : Number(match[5]),
    };
}

export function datePart(value) {
    const parts = parseLocalParts(value);

    return parts === null ? '' : `${parts.year}-${pad2(parts.month)}-${pad2(parts.day)}`;
}

export function sameDay(first, second) {
    const a = datePart(first);
    const b = datePart(second);

    return a !== '' && a === b;
}

export function formatTime(value) {
    const parts = parseLocalParts(value);
    if (parts !== null && parts.hour !== null && parts.minute !== null) {
        return `${parts.hour}:${pad2(parts.minute)}`;
    }

    // UTC čas (fetched_at) převedeme na čas prohlížeče.
    if (typeof value === 'string' && /[zZ]$/.test(value)) {
        const date = new Date(value);
        if (!Number.isNaN(date.getTime())) {
            return new Intl.DateTimeFormat('cs-CZ', {
                hour: 'numeric',
                minute: '2-digit',
            }).format(date);
        }
    }

    return DASH;
}

export function formatHour(value) {
    const parts = parseLocalParts(value);
    if (parts === null || parts.hour === null) {
        return DASH;
    }

    return `${parts.hour}:00`;
}

function weekdayDate(value) {
    const parts = parseLocalParts(value);
    if (parts === null) {
        return null;
    }

    // Poledne v UTC, aby se datum nepřeklopilo přes hranici pásma.
    return new Date(Date.UTC(parts.year, parts.month - 1, parts.day, 12));
}

function capitalize(text) {
    return text.length === 0 ? text : text[0].toLocaleUpperCase('cs-CZ') + text.slice(1);
}

export function formatWeekday(value, options = {}) {
    const date = weekdayDate(value);
    if (date === null) {
        return DASH;
    }

    const formatter = new Intl.DateTimeFormat('cs-CZ', {
        weekday: options.short ? 'short' : 'long',
        timeZone: 'UTC',
    });

    return capitalize(formatter.format(date));
}

export function formatDateShort(value) {
    const parts = parseLocalParts(value);

    return parts === null ? DASH : `${parts.day}. ${parts.month}.`;
}

export function formatDateFull(value) {
    const parts = parseLocalParts(value);

    return parts === null ? DASH : `${parts.day}. ${parts.month}. ${parts.year}`;
}

export function formatDayCard(value, referenceDate) {
    if (referenceDate && sameDay(value, referenceDate)) {
        return 'Dnes';
    }

    return formatWeekday(value, { short: true });
}

export function formatUpdated(value) {
    const time = formatTime(value);

    return time === DASH ? 'Aktualizováno —' : `Aktualizováno ${time}`;
}

export function formatFeelsLike(value) {
    return value === null || value === undefined ? 'Pocitově —' : `Pocitově ${formatTemperature(value)} °C`;
}

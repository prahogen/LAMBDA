/**
 * LAMBDA – vlastní inline SVG ikony počasí (M3).
 *
 * Mapa WMO weather_code → ikona. Žádná externí knihovna, žádný innerHTML –
 * SVG se skládá přes createElementNS, takže se do DOM nedostane cizí markup.
 */

const SVG_NS = 'http://www.w3.org/2000/svg';

const CODE_GROUPS = new Map([
    [0, 'clear'],
    [1, 'partly'],
    [2, 'partly'],
    [3, 'cloudy'],
    [45, 'fog'],
    [48, 'fog'],
    [51, 'drizzle'],
    [53, 'drizzle'],
    [55, 'drizzle'],
    [56, 'drizzle'],
    [57, 'drizzle'],
    [61, 'rain'],
    [63, 'rain'],
    [65, 'rain'],
    [66, 'rain'],
    [67, 'rain'],
    [71, 'snow'],
    [73, 'snow'],
    [75, 'snow'],
    [77, 'snow'],
    [80, 'showers'],
    [81, 'showers'],
    [82, 'showers'],
    [85, 'snow'],
    [86, 'snow'],
    [95, 'thunder'],
    [96, 'thunder'],
    [99, 'thunder'],
]);

const CODE_LABELS = new Map([
    [0, 'Jasno'],
    [1, 'Skoro jasno'],
    [2, 'Polojasno'],
    [3, 'Zataženo'],
    [45, 'Mlha'],
    [48, 'Mlha s námrazou'],
    [51, 'Slabé mrholení'],
    [53, 'Mrholení'],
    [55, 'Silné mrholení'],
    [56, 'Mrznoucí mrholení'],
    [57, 'Silné mrznoucí mrholení'],
    [61, 'Slabý déšť'],
    [63, 'Déšť'],
    [65, 'Silný déšť'],
    [66, 'Mrznoucí déšť'],
    [67, 'Silný mrznoucí déšť'],
    [71, 'Slabé sněžení'],
    [73, 'Sněžení'],
    [75, 'Silné sněžení'],
    [77, 'Sněhové zrny'],
    [80, 'Slabé přeháňky'],
    [81, 'Přeháňky'],
    [82, 'Silné přeháňky'],
    [85, 'Sněhové přeháňky'],
    [86, 'Silné sněhové přeháňky'],
    [95, 'Bouřka'],
    [96, 'Bouřka s kroupami'],
    [99, 'Silná bouřka s kroupami'],
]);

const CLOUD_LOW = 'M9.8 24h12.4a4.8 4.8 0 0 0 .8-9.53A6.7 6.7 0 0 0 10.4 13 5.6 5.6 0 0 0 9.8 24Z';
const CLOUD_MID = 'M9.8 21h12.4a4.3 4.3 0 0 0 .6-8.56 6.2 6.2 0 0 0-11.8-1.2A5.2 5.2 0 0 0 9.8 21Z';
const CLOUD_HIGH = 'M10 18h11.6a4 4 0 0 0 .5-7.96A5.9 5.9 0 0 0 11 9.1 4.9 4.9 0 0 0 10 18Z';

const SUN_RAYS = 'M16 3v3.4M16 25.6V29M3 16h3.4M25.6 16H29M6.8 6.8l2.4 2.4M22.8 22.8l2.4 2.4M25.2 6.8l-2.4 2.4M9.2 22.8l-2.4 2.4';

const ICON_SPECS = {
    sun: [
        ['circle', { cx: 16, cy: 16, r: 5.4, fill: 'currentColor', stroke: 'none' }],
        ['path', { d: SUN_RAYS }],
    ],
    moon: [
        ['path', {
            d: 'M21.4 21.7A8.3 8.3 0 0 1 10.3 7.6a8.5 8.5 0 1 0 11.1 14.1Z',
            fill: 'currentColor',
            stroke: 'none',
        }],
    ],
    partly: [
        ['circle', { cx: 11, cy: 10, r: 3.6, fill: 'currentColor', stroke: 'none' }],
        ['path', { d: 'M11 3.4v2M11 14.6v2M4.4 10h2M15.6 10h2M6.4 5.4l1.4 1.4M14.2 13.2l1.4 1.4M15.6 5.4l-1.4 1.4M7.8 13.2l-1.4 1.4' }],
        ['path', { d: CLOUD_LOW }],
    ],
    partlyNight: [
        ['path', {
            d: 'M14.6 12.8A4.5 4.5 0 0 1 8.3 6.4a4.7 4.7 0 1 0 6.3 6.4Z',
            fill: 'currentColor',
            stroke: 'none',
        }],
        ['path', { d: CLOUD_LOW }],
    ],
    cloudy: [
        ['path', { d: 'M7.8 24.5h15.9a5 5 0 0 0 .7-9.96A7.2 7.2 0 0 0 10 12.6a5.8 5.8 0 0 0-2.2 11.9Z' }],
        ['path', { d: 'M19.5 15.5h3.3a3.4 3.4 0 0 0 .4-6.77 5 5 0 0 0-9.5-.9' }],
    ],
    fog: [
        ['path', { d: CLOUD_MID }],
        ['path', { d: 'M7 24.2h18M9 27.6h14' }],
    ],
    drizzle: [
        ['path', { d: CLOUD_MID }],
        ['path', { d: 'M11.2 23.4l-.8 3.4M16.1 23.4l-.8 3.4M21 23.4l-.8 3.4' }],
    ],
    rain: [
        ['path', { d: CLOUD_HIGH }],
        ['path', { d: 'M11 21.5l-1.2 5.2M16.5 21.5l-1.2 5.2M22 21.5l-1.2 5.2' }],
    ],
    showers: [
        ['circle', { cx: 8.3, cy: 7.2, r: 2.7, fill: 'currentColor', stroke: 'none' }],
        ['path', { d: 'M8.3 1.8v1.6M2.9 7.2h1.6M4.5 3.4l1.1 1.1M12.1 3.4l-1.1 1.1' }],
        ['path', { d: 'M10.2 21h11.2a4 4 0 0 0 .5-7.96A5.9 5.9 0 0 0 11.2 12.2 4.8 4.8 0 0 0 10.2 21Z' }],
        ['path', { d: 'M12.2 24l-.9 4.2M17.8 24l-.9 4.2M23.4 24l-.9 4.2' }],
    ],
    snow: [
        ['path', { d: CLOUD_HIGH }],
        ['path', { d: 'M10.5 22.4v4M8.8 23.6l3.4 1.6M12.2 23.6l-3.4 1.6' }],
        ['path', { d: 'M16 22.4v4M14.3 23.6l3.4 1.6M17.7 23.6l-3.4 1.6' }],
        ['path', { d: 'M21.5 22.4v4M19.8 23.6l3.4 1.6M23.2 23.6l-3.4 1.6' }],
    ],
    thunder: [
        ['path', { d: CLOUD_HIGH }],
        ['path', {
            d: 'M17.6 18.8l-4.5 7h3.2l-1.2 4 5.5-8h-3.2l.2-3z',
            fill: 'currentColor',
            stroke: 'none',
        }],
    ],
};

/**
 * Vrátí kategorii ikony a český popis pro WMO kód.
 *
 * @param {number|string|null|undefined} code
 * @returns {{group: string, label: string}}
 */
export function resolveWeather(code) {
    if (code === null || code === undefined || code === '') {
        return { group: 'cloudy', label: 'Neznámý stav' };
    }

    const numeric = Number(code);
    if (!Number.isFinite(numeric)) {
        return { group: 'cloudy', label: 'Neznámý stav' };
    }

    return {
        group: CODE_GROUPS.get(numeric) ?? 'cloudy',
        label: CODE_LABELS.get(numeric) ?? 'Neznámý stav',
    };
}

export function weatherLabel(code) {
    return resolveWeather(code).label;
}

/**
 * Vytvoří inline SVG ikonu počasí.
 *
 * @param {number|string|null|undefined} code WMO weather_code.
 * @param {{isDay?: boolean, className?: string}} [options]
 * @returns {SVGElement}
 */
export function createWeatherIcon(code, options = {}) {
    const isDay = options.isDay !== false;
    const { group } = resolveWeather(code);

    let key = group;
    if (!isDay && group === 'clear') {
        key = 'moon';
    } else if (!isDay && group === 'partly') {
        key = 'partlyNight';
    }

    const spec = ICON_SPECS[key] ?? ICON_SPECS.cloudy;
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 32 32');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.8');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    if (options.className) {
        svg.setAttribute('class', options.className);
    }

    for (const [tag, attributes] of spec) {
        const node = document.createElementNS(SVG_NS, tag);
        for (const [name, value] of Object.entries(attributes)) {
            node.setAttribute(name, String(value));
        }
        svg.append(node);
    }

    return svg;
}

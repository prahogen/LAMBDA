/**
 * LAMBDA – vykreslení dat z /api/forecast do DOM (M3).
 *
 * Veškeré hodnoty z API se vkládají přes textContent / setAttribute.
 * Nikdy nepoužíváme innerHTML s daty, aby nešlo podstrčit HTML nebo skript.
 */

import { createWeatherIcon, weatherLabel } from './icons.js';
import { mascotFor, setMascot } from './mascot.js';
import {
    datePart,
    formatDateFull,
    formatDateShort,
    formatDayCard,
    formatFeelsLike,
    formatHour,
    formatHumidity,
    formatPrecipitation,
    formatPressure,
    formatProbability,
    formatTemperature,
    formatTime,
    formatUpdated,
    formatWeekday,
    formatWind,
    formatWindDirectionLong,
    formatWindSpeed,
    parseLocalParts,
    sameDay,
} from './format.js';

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== undefined && text !== null) {
        node.textContent = String(text);
    }

    return node;
}

function setText(root, selector, text) {
    const node = root.querySelector(selector);
    if (node) {
        node.textContent = text;
    }
    return node;
}

function pad2(value) {
    return String(value).padStart(2, '0');
}

function capitalize(text) {
    return text.length === 0 ? text : text[0].toLocaleUpperCase('cs-CZ') + text.slice(1);
}

function currentHourKey(currentTime) {
    const parts = parseLocalParts(currentTime);
    if (parts === null || parts.hour === null) {
        return '';
    }

    return `${parts.year}-${pad2(parts.month)}-${pad2(parts.day)}T${pad2(parts.hour)}:00`;
}

function isDaytime(time, daily) {
    if (typeof time !== 'string') {
        return true;
    }

    const day = daily.find((item) => datePart(item.time) === datePart(time));
    if (!day || typeof day.sunrise !== 'string' || typeof day.sunset !== 'string') {
        return true;
    }

    return time >= day.sunrise && time < day.sunset;
}

function degree(value) {
    const text = formatTemperature(value);

    return text === '—' ? text : `${text}°`;
}

function renderCurrent(root, current, daily, fetchedAt) {
    const card = root.querySelector('[data-current]');
    if (!card) {
        return;
    }

    const isDay = current.is_day === null || current.is_day === undefined
        ? true
        : Number(current.is_day) !== 0;
    card.classList.toggle('is-day', isDay);
    card.classList.toggle('is-night', !isDay);

    const dayBadge = root.querySelector('[data-day-badge]');
    if (dayBadge) {
        dayBadge.textContent = isDay ? 'Den' : 'Noc';
        dayBadge.classList.toggle('is-night', !isDay);
    }

    const iconTarget = root.querySelector('[data-current-icon]');
    if (iconTarget) {
        iconTarget.replaceChildren(createWeatherIcon(current.weather_code, { isDay }));
    }

    const mascot = root.querySelector('[data-mascot]');
    if (mascot) {
        setMascot(mascot, mascotFor(current.weather_code, isDay));
    }

    setText(root, '[data-current-temp]', formatTemperature(current.temperature));
    setText(
        root,
        '[data-current-desc]',
        current.weather_code === null || current.weather_code === undefined
            ? 'Data nejsou k dispozici'
            : weatherLabel(current.weather_code),
    );
    setText(root, '[data-current-feels]', formatFeelsLike(current.apparent_temperature));
    setText(root, '[data-current-updated]', formatUpdated(current.time || fetchedAt));

    setText(root, '[data-metric="humidity"]', formatHumidity(current.humidity));
    setText(root, '[data-metric="precipitation"]', formatPrecipitation(current.precipitation));
    setText(root, '[data-metric="pressure"]', formatPressure(current.pressure));

    const windNode = setText(root, '[data-metric="wind"]', formatWind(current.wind_speed, current.wind_direction));
    if (windNode) {
        const longDirection = formatWindDirectionLong(current.wind_direction);
        windNode.title = longDirection === '' ? '' : `${capitalize(longDirection)} vítr`;
    }

    const currentDay = daily.find((item) => sameDay(item.time, current.time)) ?? daily[0] ?? null;
    setText(root, '[data-metric="sunrise"]', currentDay ? formatTime(currentDay.sunrise) : '—');
    setText(root, '[data-metric="sunset"]', currentDay ? formatTime(currentDay.sunset) : '—');
}

function renderHourly(root, hourly, currentTime, daily) {
    const container = root.querySelector('[data-hourly]');
    if (!container) {
        return;
    }

    const nowHour = currentHourKey(currentTime);
    let start = 0;
    if (nowHour !== '') {
        const index = hourly.findIndex((item) => typeof item.time === 'string' && item.time >= nowHour);
        start = index >= 0 ? index : 0;
    }

    const upcoming = hourly.slice(start, start + 24);
    container.replaceChildren();

    if (upcoming.length === 0) {
        const empty = el('p', 'empty-state', 'Hodinová předpověď není k dispozici.');
        empty.setAttribute('role', 'listitem');
        container.append(empty);
        return;
    }

    const fragment = document.createDocumentFragment();
    for (const hour of upcoming) {
        const article = el('article', 'hour');
        article.setAttribute('role', 'listitem');
        if (nowHour !== '' && hour.time === nowHour) {
            article.classList.add('hour--now');
        }

        const time = formatHour(hour.time);
        const label = weatherLabel(hour.weather_code);
        const temperature = `${formatTemperature(hour.temperature)} °C`;
        const probability = formatProbability(hour.precipitation_probability);
        article.setAttribute('aria-label', `${time}, ${label}, ${temperature}, srážky ${probability}`);

        const timeNode = el('p', 'hour-time', time);
        timeNode.title = formatDateFull(hour.time);

        const iconNode = el('span', 'hour-icon');
        iconNode.append(createWeatherIcon(hour.weather_code, {
            isDay: isDaytime(hour.time, daily),
        }));

        const tempNode = el('p', 'hour-temp', temperature);
        const precipNode = el('p', 'hour-precip', probability);
        precipNode.title = 'Pravděpodobnost srážek';

        article.append(timeNode, iconNode, tempNode, precipNode);
        fragment.append(article);
    }

    container.append(fragment);
}

function renderDaily(root, daily, currentTime) {
    const container = root.querySelector('[data-daily]');
    if (!container) {
        return;
    }

    const days = daily.slice(0, 7);
    const referenceDate = datePart(currentTime) || (days[0] ? datePart(days[0].time) : '');
    container.replaceChildren();

    if (days.length === 0) {
        const empty = el('p', 'empty-state', 'Denní předpověď není k dispozici.');
        empty.setAttribute('role', 'listitem');
        container.append(empty);
        return;
    }

    const fragment = document.createDocumentFragment();
    for (const day of days) {
        const isToday = referenceDate !== '' && sameDay(day.time, referenceDate);
        const article = el('article', isToday ? 'day day--today' : 'day');
        article.setAttribute('role', 'listitem');

        const label = weatherLabel(day.weather_code);
        const maximum = degree(day.temperature_max);
        const minimum = degree(day.temperature_min);
        const probability = formatProbability(day.precipitation_probability_max);
        const wind = formatWindSpeed(day.wind_speed_max);
        article.setAttribute(
            'aria-label',
            `${formatWeekday(day.time)} ${formatDateShort(day.time)}, ${label}, maximum ${maximum}, minimum ${minimum}, srážky ${probability}, vítr ${wind}`,
        );

        const name = el('p', 'day-name', formatDayCard(day.time, referenceDate));
        name.title = formatDateFull(day.time);

        const date = el('p', 'day-date', formatDateShort(day.time));

        const iconNode = el('span', 'day-icon');
        iconNode.append(createWeatherIcon(day.weather_code, { isDay: true }));

        const temps = el('p', 'day-temps');
        temps.append(
            el('span', 'day-max', maximum),
            el('span', 'day-temp-separator', ' / '),
            el('span', 'day-min', minimum),
        );

        const precip = el('p', 'day-precip', probability);
        precip.title = 'Pravděpodobnost srážek';

        const windNode = el('p', 'day-wind', `Vítr ${wind}`);
        windNode.title = 'Maximální rychlost větru';

        article.append(name, date, iconNode, temps, precip, windNode);
        fragment.append(article);
    }

    container.append(fragment);
}

function renderCacheBadge(root, forecast) {
    const badge = root.querySelector('[data-cache-badge]');
    if (!badge) {
        return;
    }

    const cached = forecast.cached === true || forecast.from_cache === true || forecast.stale === true;
    badge.hidden = !cached;
    root.dataset.cached = cached ? 'true' : 'false';
    if (cached) {
        badge.title = 'Data pochází ze serverové cache, nemusí být úplně aktuální.';
    }
}

/**
 * Vykreslí kompletní předpověď do připravené kostry dashboardu.
 *
 * @param {HTMLElement} root Element [data-dashboard].
 * @param {object} forecast Odpověď /api/forecast.
 */
export function renderForecast(root, forecast) {
    const current = forecast?.current && typeof forecast.current === 'object' ? forecast.current : {};
    const hourly = Array.isArray(forecast?.hourly) ? forecast.hourly : [];
    const daily = Array.isArray(forecast?.daily) ? forecast.daily : [];
    const fetchedAt = typeof forecast?.fetched_at === 'string' ? forecast.fetched_at : '';
    const currentTime = typeof current.time === 'string' ? current.time : fetchedAt;

    renderCacheBadge(root, forecast ?? {});
    renderCurrent(root, current, daily, fetchedAt);
    renderHourly(root, hourly, currentTime, daily);
    renderDaily(root, daily, currentTime);
}

/**
 * Přepne vizuální stav dashboardu a naplní aria-live oblast.
 *
 * @param {HTMLElement} root Element [data-dashboard].
 * @param {'loading'|'ready'|'error'} state
 * @param {{message?: string, statusText?: string}} [options]
 */
export function setWeatherState(root, state, options = {}) {
    root.dataset.state = state;

    const grid = root.querySelector('[data-weather-grid]');
    if (grid) {
        grid.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
    }

    const errorCard = root.querySelector('[data-error]');
    if (errorCard) {
        errorCard.hidden = state !== 'error';
    }

    if (state === 'error') {
        setText(root, '[data-error-message]', options.message ?? 'Zkuste to prosím znovu.');
    }

    const status = root.querySelector('[data-weather-status]');
    if (status) {
        const statusText = options.statusText ?? {
            loading: 'Načítám předpověď…',
            ready: 'Předpověď je aktuální.',
            error: 'Předpověď se nepodařilo načíst.',
        }[state];
        status.textContent = statusText;
        status.classList.toggle('is-error', state === 'error');
    }
}

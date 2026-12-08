/**
 * LAMBDA – orchestrace dashboardu (M3).
 *
 * Načte lokalitu ze serveru nebo z localStorage, zavolá /api/forecast,
 * vykreslí data a propojí vyhledávač s navigací na /location.
 */

import { appUrl, fetchForecast, fetchJson, isAbortError } from './api.js';
import { setMascot } from './mascot.js';
import { initSearch } from './search.js';
import { renderForecast, setWeatherState } from './render.js';
import { renderWeatherChart } from './charts.js';

const LAST_LOCATION_KEY = 'lambda:last';
const FAVORITES_KEY = 'lambda:favorites';
const DEVICE_LOCATION_KEY = 'lambda:geo';
const DEVICE_LOCATION_MAX_AGE_MS = 30 * 24 * 60 * 60 * 1000;

const DEFAULT_SUBTITLE = 'Aktuální podmínky a předpověď na 7 dní.';

function readJson(key) {
    try {
        const raw = window.localStorage.getItem(key);
        return raw === null ? null : JSON.parse(raw);
    } catch {
        return null;
    }
}

function writeJson(key, value) {
    try {
        window.localStorage.setItem(key, JSON.stringify(value));
        return true;
    } catch {
        return false;
    }
}

function cleanText(value, maxLength = 100) {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return '';
    }

    return String(value).trim().replace(/\s+/g, ' ').slice(0, maxLength);
}

/**
 * @param {unknown} value
 * @returns {{lat: number, lon: number, name: string, country: string, admin1: string}|null}
 */
export function normalizeLocation(value) {
    if (!value || typeof value !== 'object') {
        return null;
    }

    const lat = Number(value.lat ?? value.latitude);
    const lon = Number(value.lon ?? value.longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lon) || lat < -90 || lat > 90 || lon < -180 || lon > 180) {
        return null;
    }

    return {
        lat,
        lon,
        name: cleanText(value.name, 100) || 'Vybraná lokalita',
        country: cleanText(value.country, 100),
        admin1: cleanText(value.admin1, 100),
    };
}

export function getLastLocation() {
    // Po přejmenování z ATMOS zůstává starý klíč, ať uživatel nepřijde o uloženou lokalitu.
    return normalizeLocation(readJson(LAST_LOCATION_KEY) ?? readJson('atmos:last'));
}

export function saveLastLocation(location) {
    const normalized = normalizeLocation(location);
    if (!normalized) {
        return null;
    }

    writeJson(LAST_LOCATION_KEY, {
        ...normalized,
        savedAt: new Date().toISOString(),
    });

    return normalized;
}

/**
 * Poslední poloha zjištěná z prohlížeče – používá se jako offline/záložní
 * varianta, když uživatel přístup k poloze zablokuje.
 *
 * @returns {{lat: number, lon: number, name: string, country: string, admin1: string}|null}
 */
function getCachedDeviceLocation() {
    const stored = readJson(DEVICE_LOCATION_KEY);
    const location = normalizeLocation(stored);
    if (!location) {
        return null;
    }

    const savedAt = Date.parse(String(stored?.savedAt ?? ''));
    if (!Number.isFinite(savedAt) || Date.now() - savedAt > DEVICE_LOCATION_MAX_AGE_MS) {
        return null;
    }

    return location;
}

function saveDeviceLocation(location) {
    const normalized = normalizeLocation(location);
    if (!normalized) {
        return;
    }

    writeJson(DEVICE_LOCATION_KEY, {
        ...normalized,
        savedAt: new Date().toISOString(),
    });
}

/**
 * @returns {Promise<'granted'|'prompt'|'denied'>}
 */
async function geolocationPermissionState() {
    if (!navigator.permissions || typeof navigator.permissions.query !== 'function') {
        return 'prompt';
    }

    try {
        const status = await navigator.permissions.query({ name: 'geolocation' });
        return status.state;
    } catch {
        return 'prompt';
    }
}

/**
 * @returns {Promise<{lat: number, lon: number}|null>}
 */
function requestDevicePosition() {
    if (!('geolocation' in navigator)) {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        navigator.geolocation.getCurrentPosition(
            (position) => resolve({
                lat: position.coords.latitude,
                lon: position.coords.longitude,
            }),
            () => resolve(null),
            {
                enableHighAccuracy: false,
                timeout: 8000,
                maximumAge: 5 * 60 * 1000,
            },
        );
    });
}

/**
 * Zjistí polohu zařízení a zkusí ji převést na název místa.
 * Nikdy nevyhazuje – při neúspěchu vrací null.
 *
 * @returns {Promise<{lat: number, lon: number, name: string, country: string, admin1: string}|null>}
 */
async function detectDeviceLocation() {
    if ((await geolocationPermissionState()) === 'denied') {
        return null;
    }

    const coords = await requestDevicePosition();
    if (!coords) {
        return null;
    }

    let resolved = null;
    try {
        const data = await fetchJson('/api/reverse', coords, { timeout: 12000 });
        resolved = normalizeLocation(data?.location ?? null);
    } catch {
        resolved = null;
    }

    const location = resolved
        ? { ...resolved, lat: coords.lat, lon: coords.lon }
        : { lat: coords.lat, lon: coords.lon, name: 'Vaše poloha', country: '', admin1: '' };

    saveDeviceLocation(location);

    return location;
}

/**
 * Příprava pro M4 – oblíbené lokality v localStorage.
 * Zatím se jen čte/zapisuje pole, UI přijde v dalším milníku.
 */
export function getFavorites() {
    const stored = readJson(FAVORITES_KEY);
    if (!Array.isArray(stored)) {
        return [];
    }

    return stored.map(normalizeLocation).filter((item) => item !== null);
}

export function saveFavorites(favorites) {
    if (!Array.isArray(favorites)) {
        return false;
    }

    return writeJson(
        FAVORITES_KEY,
        favorites.map(normalizeLocation).filter((item) => item !== null),
    );
}

function locationFromDataset(root) {
    const fallback = normalizeLocation({
        lat: root.dataset.defaultLat,
        lon: root.dataset.defaultLon,
        name: root.dataset.defaultName,
    });

    return normalizeLocation({
        lat: root.dataset.lat,
        lon: root.dataset.lon,
        name: root.dataset.name,
        country: root.dataset.country,
        admin1: root.dataset.admin1,
    }) ?? fallback;
}

function sameCoordinates(first, second) {
    return Math.abs(first.lat - second.lat) < 0.0005
        && Math.abs(first.lon - second.lon) < 0.0005;
}

function subtitleFor(location) {
    const name = location.name.toLocaleLowerCase('cs');
    const parts = [location.country, location.admin1]
        .filter((part) => part !== '' && part.toLocaleLowerCase('cs') !== name);

    return parts.length > 0 ? parts.join(' · ') : DEFAULT_SUBTITLE;
}

function updateHeader(location) {
    const title = document.querySelector('[data-location-title]');
    if (title) {
        title.textContent = location.name;
    }

    const subtitle = document.querySelector('[data-location-subtitle]');
    if (subtitle) {
        subtitle.textContent = subtitleFor(location);
    }

    document.title = `${location.name} – LAMBDA`;
}

function updateMascot(root, pose) {
    const mascot = root.querySelector('[data-mascot]');
    if (mascot) {
        setMascot(mascot, pose);
    }
}

function coordinateText(value) {
    return String(Number(value.toFixed(4)));
}

function buildLocationUrl(location) {
    const params = new URLSearchParams({
        lat: coordinateText(location.lat),
        lon: coordinateText(location.lon),
        name: location.name,
    });

    if (location.country !== '') {
        params.set('country', location.country);
    }
    if (location.admin1 !== '') {
        params.set('admin1', location.admin1);
    }

    return `${appUrl('/location')}?${params.toString()}`;
}

/**
 * Inicializace dashboardu. Volá se z app.js podle data-page="dashboard".
 *
 * @param {HTMLElement} root Element [data-dashboard].
 */
export function initDashboard(root) {
    if (!root) {
        return;
    }

    const serverLocation = locationFromDataset(root);
    if (!serverLocation) {
        setWeatherState(root, 'error', { message: 'Chybí platné souřadnice lokality.' });
        return;
    }

    const isLocationPage = root.dataset.mode === 'location';
    let location = serverLocation;

    const storedLocation = getLastLocation();
    if (isLocationPage && storedLocation && sameCoordinates(storedLocation, serverLocation)) {
        // Server zná jen jméno a souřadnice, bohatší metadata vezmeme z posledního výběru.
        location = {
            ...serverLocation,
            country: serverLocation.country || storedLocation.country,
            admin1: serverLocation.admin1 || storedLocation.admin1,
        };
    }

    updateHeader(location);

    const chartCanvas = root.querySelector('#weather-chart');
    let activeRange = '24h';
    let lastForecast = null;

    function updateChart(forecast) {
        if (!chartCanvas) {
            return;
        }
        const hourly = Array.isArray(forecast?.hourly) ? forecast.hourly : [];
        const hours = activeRange === '24h' ? 24 : activeRange === '7d' ? 168 : 336;
        const slice = hourly.slice(0, hours);
        renderWeatherChart(chartCanvas, [
            {
                label: 'Teplota',
                unit: '°C',
                color: 'var(--color-accent)',
                data: slice.map((point) => ({ t: point.time, value: point.temperature })),
            },
            {
                label: 'Srážky',
                unit: 'mm',
                color: 'var(--color-success)',
                data: slice.map((point) => ({ t: point.time, value: point.precipitation })),
            },
        ], { range: activeRange, height: 260 });
    }

    let controller = null;

    function load(forecastLocation) {
        if (controller) {
            controller.abort();
        }

        const currentController = new AbortController();
        controller = currentController;
        setWeatherState(root, 'loading');
        updateMascot(root, 'mraky');

        fetchForecast(forecastLocation, { signal: currentController.signal })
            .then((forecast) => {
                if (controller !== currentController) {
                    return;
                }

                renderForecast(root, forecast);
                updateChart(forecast);
                lastForecast = forecast;
                const cached = forecast?.cached === true
                    || forecast?.from_cache === true
                    || forecast?.stale === true;
                setWeatherState(root, 'ready', {
                    statusText: cached
                        ? 'Předpověď načtena ze serverové cache.'
                        : 'Předpověď je aktuální.',
                });

                if (isLocationPage) {
                    saveLastLocation(forecastLocation);
                }
            })
            .catch((error) => {
                if (controller !== currentController || isAbortError(error)) {
                    return;
                }

                setWeatherState(root, 'error', {
                    message: error?.message || 'Zkuste to prosím znovu.',
                });
                updateMascot(root, 'bourka');
            })
            .finally(() => {
                if (controller === currentController) {
                    controller = null;
                }
            });
    }

    const retry = root.querySelector('[data-retry]');
    if (retry) {
        retry.addEventListener('click', () => load(location));
    }

    initSearch({
        onSelect(place) {
            const selected = normalizeLocation(place);
            if (!selected) {
                return;
            }

            saveLastLocation(selected);
            window.location.assign(buildLocationUrl(selected));
        },
    });

    const rangeGroup = root.querySelector('.chart-range');
    if (rangeGroup) {
        rangeGroup.addEventListener('click', (event) => {
            const button = event.target.closest('[data-range]');
            if (!button || button.classList.contains('is-active')) {
                return;
            }
            rangeGroup.querySelectorAll('.chart-range-button').forEach((button) => {
                button.classList.remove('is-active');
            });
            button.classList.add('is-active');
            activeRange = button.dataset.range ?? '24h';
            if (lastForecast) {
                updateChart(lastForecast);
            }
        });
    }

    const geolocateButton = document.querySelector('[data-geolocate]');

    function applyLocation(next) {
        location = next;
        updateHeader(location);
        load(location);
    }

    async function useDeviceLocation(announce) {
        if (announce) {
            setWeatherState(root, 'loading', { statusText: 'Zjišťuji vaši polohu…' });
            updateMascot(root, 'mraky');
        }
        if (geolocateButton) {
            geolocateButton.disabled = true;
        }

        const detected = await detectDeviceLocation();

        if (geolocateButton) {
            geolocateButton.disabled = false;
        }
        if (detected) {
            // Stejnou lokalitu znovu nenačítáme – jen aktualizujeme hlavičku.
            if (sameCoordinates(location, detected)) {
                updateHeader(detected);
            } else {
                applyLocation(detected);
            }

            return true;
        }

        return false;
    }

    if (geolocateButton) {
        geolocateButton.addEventListener('click', async () => {
            if (geolocateButton.disabled) {
                return;
            }

            const detected = await useDeviceLocation(true);
            if (!detected) {
                setWeatherState(root, 'error', {
                    message: 'Polohu se nepodařilo zjistit. Povolte přístup k poloze v prohlížeči, nebo lokalitu vyhledejte.',
                });
                updateMascot(root, 'bourka');
            }
        });
    }

    if (isLocationPage) {
        load(location);
        return;
    }

    // Nejdřív hned zobrazíme předpověď pro známou lokalitu, aby stránka
    // nečekala na povolení geolokace. Polohu zjišťujeme paralelně a dashboard
    // případně přepneme, jakmile je k dispozici.
    applyLocation(getLastLocation() ?? getCachedDeviceLocation() ?? serverLocation);
    useDeviceLocation(false);
}

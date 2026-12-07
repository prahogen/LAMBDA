/**
 * LAMBDA – mapa s radarovou vrstvou RainViewer (M5).
 *
 * Leaflet mapa s tmavými dlaždicemi CartoDB Dark Matter (bez API klíče),
 * radarová vrstva s časovou osou (posledních ~6 snímků, přehrávání/pauza, rychlost)
 * a markery oblíbených lokalit z tabulky `favorites`.
 */

import { appUrl, fetchJson } from './api.js';

const BASE_MAP_URL = 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png';
const BASE_MAP_ATTRIBUTION =
    '&copy; <a href="https://carto.com/attributions" target="_blank" rel="noopener">CARTO</a>';
const RADAR_ATTRIBUTION = 'Radar: <a href="https://rainviewer.com" target="_blank" rel="noopener">RainViewer</a>';

// Souřadnice střední Evropy (výchozí pohled na ČR).
const DEFAULT_CENTER = [50.088, 14.421];
const DEFAULT_ZOOM = 7;
const CZECH_BOUNDS = [[48.5, 11.5], [51.2, 19.5]];

function escapeHtml(text) {
    const element = document.createElement('div');
    element.textContent = String(text ?? '');
    return element.innerHTML;
}

function formatTime(unixSeconds) {
    return new Date(Number(unixSeconds) * 1000).toLocaleTimeString('cs-CZ', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

/**
 * @param {HTMLElement} root Element [data-map].
 */
export function initMap(root) {
    if (!root) {
        return;
    }

    if (typeof L === 'undefined') {
        console.warn('Leaflet se nepodařilo načíst.');
        return;
    }

    const mapEl = root.querySelector('#map');
    const timelineEl = root.querySelector('[data-radar-timeline]');
    const statusEl = root.querySelector('[data-radar-status]');
    const playBtn = root.querySelector('[data-radar-play]');
    const speedBtn = root.querySelector('[data-radar-speed]');

    if (!mapEl) {
        return;
    }

    const favorites = (() => {
        try {
            return JSON.parse(root.dataset.favorites ?? '[]');
        } catch {
            return [];
        }
    })();

    const map = L.map(mapEl, {
        zoomControl: true,
        attributionControl: true,
        touchZoom: true,
        scrollWheelZoom: true,
    }).setView(DEFAULT_CENTER, DEFAULT_ZOOM);

    L.tileLayer(BASE_MAP_URL, {
        attribution: BASE_MAP_ATTRIBUTION + ' · ' + RADAR_ATTRIBUTION,
    }).addTo(map);

    let radarLayer = null;
    let frames = [];
    let template = '';
    let timer = null;
    let playing = false;
    let speed = 1;
    let activeIndex = 0;

    function setStatus(text) {
        if (statusEl) {
            statusEl.textContent = String(text);
        }
    }

    function setPlaying(state) {
        playing = state;
        if (playBtn) {
            playBtn.textContent = state ? '⏸ Pauza' : '▶ Přehrávat';
        }
        state ? startTimer() : stopTimer();
    }

    function startTimer() {
        stopTimer();
        timer = setInterval(() => {
            activeIndex = (activeIndex + 1) % frames.length;
            showFrame(activeIndex);
        }, Math.max(400, 1000 / speed));
    }

    function stopTimer() {
        if (timer) {
            clearInterval(timer);
            timer = null;
        }
    }

    function renderTimeline() {
        if (!timelineEl) {
            return;
        }
        timelineEl.innerHTML = '';

        // Časová osa od nejstaršího po nejnovější snímek.
        const ordered = [...frames].sort((first, second) => first.time - second.time);
        ordered.forEach((frame, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'radar-frame' + (index === activeIndex ? ' is-active' : '');
            button.textContent = formatTime(frame.time);
            button.addEventListener('click', () => {
                stopTimer();
                playing = false;
                if (playBtn) {
                    playBtn.textContent = '▶ Přehrávat';
                }
                activeIndex = index;
                showFrame(index);
            });
            timelineEl.appendChild(button);
        });
    }

    function frameUrl(frame) {
        if (!template) {
            return '';
        }
        return template.replace('{time}', String(frame.time));
    }

    function showFrame(index) {
        if (frames.length === 0 || !template || !radarLayer) {
            return;
        }

        activeIndex = ((index % frames.length) + frames.length) % frames.length;
        const frame = frames[activeIndex];
        radarLayer.setUrl(frameUrl(frame));

        if (timelineEl) {
            timelineEl.querySelectorAll('.radar-frame').forEach((button, index) => {
                button.classList.toggle('is-active', index === activeIndex);
            });
        }

        setStatus('Snímek: ' + formatTime(frame.time));
    }

    async function loadRadar() {
        try {
            setStatus('Načítám radarová data…');

            const data = await fetchJson('/api/tiles');
            const payload = data && data.tiles ? data.tiles : {};
            template = payload.tiles || '';

            frames = (Array.isArray(payload.frames) ? payload.frames : [])
                .map((frame) => ({
                    time: Number(frame.time),
                    path: String(frame.path ?? ''),
                }))
                .filter((frame) => Number.isFinite(frame.time))
                .sort((first, second) => first.time - second.time);

            if (frames.length === 0) {
                setStatus('Radarová data nejsou k dispozici.');
                return;
            }

            activeIndex = frames.length - 1;
            radarLayer = L.tileLayer(frameUrl(frames[activeIndex]), {
                attribution: RADAR_ATTRIBUTION,
                opacity: 0.85,
                updateWhenIdle: false,
            }).addTo(map);

            map.fitBounds(CZECH_BOUNDS);
            renderTimeline();
            showFrame(activeIndex);
            setStatus('Radar: nejnovější snímek');
        } catch {
            setStatus('Radarová data se nepodařila načíst.');
        }
    }

    if (playBtn) {
        playBtn.addEventListener('click', () => setPlaying(!playing));
    }

    if (speedBtn) {
        speedBtn.addEventListener('click', () => {
            speed = speed === 1 ? 2 : speed === 2 ? 0.5 : 1;
            speedBtn.textContent = 'Rychlost: ' + speed + '×';
            if (playing) {
                startTimer();
            }
        });
    }

    // Markery oblíbených lokalit (z datového atributu, původně z tabulky favorites).
    favorites.forEach((favorite) => {
        const lat = Number(favorite.lat);
        const lon = Number(favorite.lon);
        if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
            return;
        }

        const marker = L.marker([lat, lon]).addTo(map);

        const name = escapeHtml(favorite.name ?? '');
        const country = escapeHtml(favorite.country ?? '');
        const url =
            appUrl('/location') +
            '?lat=' +
            String(lat) +
            '&lon=' +
            String(lon) +
            '&name=' +
            encodeURIComponent(String(favorite.name ?? '')) +
            (country !== '' ? '&country=' + encodeURIComponent(country) : '');

        const content = document.createElement('div');
        content.innerHTML =
            '<strong>' +
            name +
            '</strong>' +
            (country !== '' ? '<br><span style="opacity:.75; font-size:.9em;">' + country + '</span>' : '') +
            '<br><a href="' +
            escapeHtml(url) +
            '">Detail lokality →</a>';
        marker.bindPopup(content);
    });

    loadRadar();

    stopTimer();
    window.addEventListener(
        'beforeunload',
        () => {
            stopTimer();
        },
        { once: true }
    );
}

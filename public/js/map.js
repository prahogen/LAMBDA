/**
 * LAMBDA – interaktivní mapa (M5, přepracováno).
 *
 * Leaflet s tmavými dlaždicemi (CartoDB Dark Matter, záložní Esri/OSM),
 * přepínač Svět / Evropa / Česko, kliknutí do mapy pro rychlou předpověď,
 * RainViewer radar s časovou osou a markery oblíbených lokalit.
 */

import { appUrl, fetchJson } from './api.js';
import { weatherLabel } from './icons.js';

const BASE_MAPS = [
    {
        carto: true,
        url: 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors, &copy; <a href="https://carto.com/attributions" target="_blank" rel="noopener">CARTO</a>',
    },
    {
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}',
        attribution: 'Tiles &copy; Esri',
    },
    {
        url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
    },
];

const RADAR_ATTRIBUTION = 'Radar: <a href="https://rainviewer.com" target="_blank" rel="noopener">RainViewer</a>';

const REGIONS = {
    world: { center: [20, 8], zoom: 2 },
    europe: { bounds: [[34, -12], [72, 45]] },
    czechia: { bounds: [[48.5, 12.0], [51.1, 18.9]] },
};

const REGION_KEY = 'lambda:map-region';
const GEO_KEY = 'lambda:geo';

function formatNumber(value, maximumFractionDigits = 1) {
    const numeric = Number(value);
    if (!Number.isFinite(numeric)) {
        return '—';
    }

    return new Intl.NumberFormat('cs-CZ', {
        maximumFractionDigits,
    }).format(numeric);
}

function formatTime(unixSeconds) {
    return new Date(Number(unixSeconds) * 1000).toLocaleTimeString('cs-CZ', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

function readJson(key) {
    try {
        const raw = window.localStorage.getItem(key);
        return raw === null ? null : JSON.parse(raw);
    } catch {
        return null;
    }
}

function locationUrl(lat, lon, name, country = '', admin1 = '') {
    const params = new URLSearchParams({
        lat: Number(lat).toFixed(4),
        lon: Number(lon).toFixed(4),
        name,
    });
    if (country !== '') {
        params.set('country', country);
    }
    if (admin1 !== '') {
        params.set('admin1', admin1);
    }

    return `${appUrl('/location')}?${params.toString()}`;
}

function buildPopupBase(lat, lon, name) {
    const node = document.createElement('div');
    node.className = 'map-popup';

    const title = document.createElement('strong');
    title.className = 'map-popup-title';
    title.textContent = name;

    const coords = document.createElement('p');
    coords.className = 'map-popup-coords';
    coords.textContent = `${Number(lat).toFixed(4)}° N, ${Number(lon).toFixed(4)}° E`;

    const temperature = document.createElement('p');
    temperature.className = 'map-popup-temperature';
    temperature.textContent = '— °C';

    const description = document.createElement('p');
    description.className = 'map-popup-description';
    description.textContent = 'Načítám předpověď…';

    const metrics = document.createElement('p');
    metrics.className = 'map-popup-metrics';
    metrics.textContent = '';

    const link = document.createElement('a');
    link.className = 'map-popup-link';
    link.textContent = 'Otevřít detail →';
    link.href = locationUrl(lat, lon, name);

    node.append(title, coords, temperature, description, metrics, link);

    return { node, title, temperature, description, metrics, link };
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
        const mapEl = root.querySelector('#map');
        if (mapEl) {
            mapEl.textContent = 'Mapu se nepodařilo načíst. Zkuste obnovit stránku.';
        }
        return;
    }

    const mapEl = root.querySelector('#map');
    const timelineEl = root.querySelector('[data-radar-timeline]');
    const statusEl = root.querySelector('[data-radar-status]');
    const playBtn = root.querySelector('[data-radar-play]');
    const speedBtn = root.querySelector('[data-radar-speed]');
    const regionButtons = [...root.querySelectorAll('[data-region]')];

    // CARTO Basemaps klíč z config.php (nepovinný – bez něj vznikne vodoznak).
    const cartoKey = (root.dataset.cartoKey ?? '').trim();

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
        zoomControl: false,
        attributionControl: true,
        worldCopyJump: true,
        minZoom: 2,
        maxZoom: 18,
        zoomSnap: 0.5,
        preferCanvas: true,
    });

    L.control.zoom({ position: 'bottomright' }).addTo(map);

    const basePane = map.createPane('basePane');
    basePane.style.zIndex = '200';
    const radarPane = map.createPane('radarPane');
    radarPane.style.zIndex = '300';

    // Základní mapa s automatickým přepnutím na záložního poskytovatele dlaždic.
    let providerIndex = 0;
    let tileErrors = 0;
    let switching = false;

    function addBaseLayer() {
        const spec = BASE_MAPS[providerIndex];
        const tileUrl = spec.carto && cartoKey !== ''
            ? spec.url + (spec.url.includes('?') ? '&' : '?') + 'key=' + encodeURIComponent(cartoKey)
            : spec.url;
        const layer = L.tileLayer(tileUrl, {
            attribution: spec.attribution,
            pane: 'basePane',
            detectRetina: true,
            maxZoom: 19,
        });

        layer.on('tileerror', () => {
            tileErrors += 1;
            if (tileErrors < 4 || switching || providerIndex >= BASE_MAPS.length - 1) {
                return;
            }

            switching = true;
            map.removeLayer(layer);
            providerIndex += 1;
            tileErrors = 0;
            switching = false;
            addBaseLayer();
        });

        layer.addTo(map);
    }

    addBaseLayer();

    // ---- Přepínač Svět / Evropa / Česko ------------------------------------

    function applyRegion(name, animate = true) {
        const region = REGIONS[name] ?? REGIONS.czechia;

        regionButtons.forEach((button) => {
            button.classList.toggle('is-active', button.dataset.region === name);
        });

        try {
            window.localStorage.setItem(REGION_KEY, name);
        } catch {
            // localStorage nemusí být dostupný – nevadí.
        }

        if (region.bounds) {
            if (animate) {
                map.flyToBounds(region.bounds, { padding: [24, 24], duration: 0.9 });
            } else {
                map.fitBounds(region.bounds, { padding: [24, 24] });
            }
            return;
        }

        if (animate) {
            map.flyTo(region.center, region.zoom, { duration: 0.9 });
        } else {
            map.setView(region.center, region.zoom);
        }
    }

    const savedRegion = readJson(REGION_KEY);
    const initialRegion = typeof savedRegion === 'string' && REGIONS[savedRegion]
        ? savedRegion
        : 'czechia';

    applyRegion(initialRegion, false);

    regionButtons.forEach((button) => {
        button.addEventListener('click', () => {
            applyRegion(button.dataset.region ?? 'czechia');
        });
    });

    // ---- Kliknutí do mapy → rychlá předpověď -------------------------------

    let probeMarker = null;
    let probeSequence = 0;

    async function openProbe(lat, lon) {
        if (probeMarker) {
            map.removeLayer(probeMarker);
        }

        const sequence = ++probeSequence;
        const popup = buildPopupBase(lat, lon, 'Vybrané místo');

        probeMarker = L.circleMarker([lat, lon], {
            radius: 8,
            color: '#6fd3e8',
            weight: 2,
            opacity: 1,
            fillColor: '#6fd3e8',
            fillOpacity: 0.35,
            pane: 'markerPane',
        }).addTo(map);

        probeMarker.bindPopup(popup.node, {
            maxWidth: 300,
            minWidth: 230,
            className: 'map-popup-wrap',
            autoPan: true,
        }).openPopup();

        const coords = {
            lat: Number(lat).toFixed(4),
            lon: Number(lon).toFixed(4),
        };

        const [forecastResult, placeResult] = await Promise.allSettled([
            fetchJson('/api/forecast', coords),
            fetchJson('/api/reverse', coords),
        ]);

        if (sequence !== probeSequence) {
            return;
        }

        const place = placeResult.status === 'fulfilled'
            ? placeResult.value?.location ?? null
            : null;
        if (place && typeof place.name === 'string' && place.name !== '') {
            popup.title.textContent = place.name;
            popup.link.href = locationUrl(
                lat,
                lon,
                place.name,
                typeof place.country === 'string' ? place.country : '',
                typeof place.admin1 === 'string' ? place.admin1 : '',
            );
        }

        const forecast = forecastResult.status === 'fulfilled' ? forecastResult.value : null;
        const current = forecast?.current;
        if (!current || typeof current !== 'object') {
            popup.description.textContent = 'Předpověď se nepodařilo načíst.';
            return;
        }

        popup.temperature.textContent = `${formatNumber(current.temperature)} °C`;
        popup.description.textContent = weatherLabel(current.weather_code);
        popup.metrics.textContent =
            `Srážky ${formatNumber(current.precipitation)} mm · Vítr ${formatNumber(current.wind_speed)} km/h`;
    }

    map.on('click', (event) => {
        openProbe(event.latlng.lat, event.latlng.lng);
    });

    // ---- Markery oblíbených lokalit a polohy zařízení ----------------------

    function addPlaceMarker(lat, lon, name, country, detected = false) {
        const marker = L.circleMarker([lat, lon], {
            radius: detected ? 7 : 6,
            color: detected ? '#6fd3e8' : '#8b8ad9',
            weight: 2,
            opacity: 1,
            fillColor: detected ? '#6fd3e8' : '#8b8ad9',
            fillOpacity: 0.5,
            pane: 'markerPane',
        }).addTo(map);

        const popup = buildPopupBase(lat, lon, name || 'Lokalita');
        popup.temperature.remove();
        popup.description.remove();
        popup.metrics.textContent = detected ? 'Poloha zjištěná prohlížečem.' : (country || '');
        popup.link.href = locationUrl(lat, lon, name || 'Lokalita', country || '');
        marker.bindPopup(popup.node, { maxWidth: 280, minWidth: 200 });
    }

    favorites.forEach((favorite) => {
        const lat = Number(favorite.lat);
        const lon = Number(favorite.lon);
        if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
            return;
        }

        addPlaceMarker(
            lat,
            lon,
            typeof favorite.name === 'string' ? favorite.name : 'Oblíbená lokalita',
            typeof favorite.country === 'string' ? favorite.country : '',
        );
    });

    const detectedLocation = readJson(GEO_KEY);
    const detectedLat = Number(detectedLocation?.lat);
    const detectedLon = Number(detectedLocation?.lon);
    if (Number.isFinite(detectedLat) && Number.isFinite(detectedLon)) {
        addPlaceMarker(
            detectedLat,
            detectedLon,
            typeof detectedLocation?.name === 'string' ? detectedLocation.name : 'Vaše poloha',
            typeof detectedLocation?.country === 'string' ? detectedLocation.country : '',
            true,
        );
    }

    // ---- Radar RainViewer --------------------------------------------------

    let radarLayer = null;
    let radarHost = '';
    let frames = [];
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
        if (state) {
            startTimer();
        } else {
            stopTimer();
        }
    }

    function startTimer() {
        stopTimer();
        if (frames.length < 2) {
            return;
        }

        timer = window.setInterval(() => {
            showFrame((activeIndex + 1) % frames.length);
        }, Math.max(350, 900 / speed));
    }

    function stopTimer() {
        if (timer) {
            window.clearInterval(timer);
            timer = null;
        }
    }

    function frameUrl(frame) {
        return `${radarHost}${frame.path}/256/{z}/{x}/{y}/2/1_1.png`;
    }

    function showFrame(index) {
        if (frames.length === 0) {
            return;
        }

        activeIndex = ((index % frames.length) + frames.length) % frames.length;
        const frame = frames[activeIndex];

        if (radarLayer) {
            radarLayer.setUrl(frameUrl(frame));
        }

        if (timelineEl) {
            timelineEl.querySelectorAll('.radar-frame').forEach((button, buttonIndex) => {
                button.classList.toggle('is-active', buttonIndex === activeIndex);
            });
        }

        setStatus(
            (frame.type === 'forecast' ? 'Předpověď radaru: ' : 'Snímek: ') + formatTime(frame.time),
        );
    }

    function renderTimeline() {
        if (!timelineEl) {
            return;
        }

        timelineEl.replaceChildren();
        frames.forEach((frame, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'radar-frame';
            if (frame.type === 'forecast') {
                button.classList.add('radar-frame--forecast');
            }
            button.textContent = (frame.type === 'forecast' ? '+' : '') + formatTime(frame.time);
            button.addEventListener('click', () => {
                setPlaying(false);
                showFrame(index);
            });
            timelineEl.appendChild(button);
        });
    }

    async function loadRadar() {
        try {
            setStatus('Načítám radarová data…');

            const data = await fetchJson('/api/tiles');
            const payload = data?.tiles ?? null;
            if (!payload || !Array.isArray(payload.frames) || typeof payload.host !== 'string') {
                setStatus('Radarová data nejsou k dispozici.');
                return;
            }

            radarHost = payload.host.replace(/\/+$/, '');
            frames = payload.frames
                .map((frame) => ({
                    time: Number(frame.time),
                    path: String(frame.path ?? ''),
                    type: frame.type === 'forecast' ? 'forecast' : 'past',
                }))
                .filter((frame) => Number.isFinite(frame.time) && frame.time > 0 && frame.path !== '');

            if (frames.length === 0) {
                setStatus('Radarová data nejsou k dispozici.');
                return;
            }

            // Nejnovejší skutečný snímek (předpovědní snímky jdou až za ním).
            let latestPast = -1;
            frames.forEach((frame, index) => {
                if (frame.type === 'past') {
                    latestPast = index;
                }
            });
            activeIndex = latestPast >= 0 ? latestPast : frames.length - 1;

            radarLayer = L.tileLayer(frameUrl(frames[activeIndex]), {
                attribution: RADAR_ATTRIBUTION,
                opacity: 0.8,
                pane: 'radarPane',
                updateWhenIdle: false,
                // RainViewer poskytuje radarové dlaždice jen do zoomu 7.
                // Při větším přiblížení je Leaflet zvětší (jinak vrací
                // dlaždici s textem "Zoom level not supported").
                maxNativeZoom: 7,
                maxZoom: 18,
            }).addTo(map);

            renderTimeline();
            showFrame(activeIndex);
        } catch {
            setStatus('Radarová data se nepodařila načíst.');
        }
    }

    if (playBtn) {
        playBtn.addEventListener('click', () => setPlaying(!playing));
    }

    if (speedBtn) {
        speedBtn.addEventListener('click', () => {
            speed = speed === 1 ? 2 : speed === 0.5 ? 1 : 0.5;
            speedBtn.textContent = 'Rychlost: ' + speed + '×';
            if (playing) {
                startTimer();
            }
        });
    }

    loadRadar();

    window.addEventListener(
        'beforeunload',
        () => {
            stopTimer();
        },
        { once: true },
    );
}

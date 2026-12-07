/**
 * LAMBDA – tenký fetch wrapper pro serverové API (M3).
 *
 * Všechna volání jdou na vlastní PHP proxy, nikdy přímo na externí API.
 * Jednotný chybový formát: ApiError s kódem a HTTP statusem.
 */

export class ApiError extends Error {
    /**
     * @param {string} message Uživatelsky čitelná zpráva.
     * @param {{code?: string, status?: number}} [options]
     */
    constructor(message, options = {}) {
        super(message);
        this.name = 'ApiError';
        this.code = options.code ?? 'http';
        this.status = options.status ?? 0;
    }
}

export function isAbortError(error) {
    return Boolean(error) && error.name === 'AbortError';
}

/**
 * Vytvoří URL v rámci aplikace. Respektuje případné umístění v podadresáři
 * (na hostingu např. /lambda) přes data-base z layoutu.
 */
export function appUrl(path) {
    const base = String(document.body?.dataset.base ?? '/').replace(/\/+$/, '');
    const normalized = path.startsWith('/') ? path : `/${path}`;

    return `${base}${normalized}`;
}

function buildUrl(path, params) {
    const url = new URL(appUrl(path), window.location.origin);
    if (params) {
        for (const [key, value] of Object.entries(params)) {
            if (value !== null && value !== undefined && value !== '') {
                url.searchParams.set(key, String(value));
            }
        }
    }

    return url.toString();
}

/**
 * Načte JSON z API. Timeout je výchozně 10 s (server má cURL timeout 8 s).
 *
 * @param {string} path Cesta v rámci aplikace, např. /api/forecast.
 * @param {{params?: Record<string, string|number>, timeout?: number, signal?: AbortSignal}} [options]
 * @returns {Promise<any>}
 */
async function requestJson(path, options = {}) {
    const { params = null, timeout = 10000, signal = null } = options;
    const controller = new AbortController();
    let timedOut = false;

    const timer = window.setTimeout(() => {
        timedOut = true;
        controller.abort();
    }, Math.max(1, timeout));

    const forwardAbort = () => controller.abort();
    if (signal) {
        if (signal.aborted) {
            controller.abort();
        } else {
            signal.addEventListener('abort', forwardAbort, { once: true });
        }
    }

    try {
        let response;
        try {
            response = await fetch(buildUrl(path, params), {
                method: 'GET',
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
        } catch (error) {
            if (error?.name === 'AbortError') {
                if (timedOut) {
                    throw new ApiError('Server neodpověděl včas. Zkuste to prosím znovu.', {
                        code: 'timeout',
                    });
                }
                throw error;
            }
            throw new ApiError('Nepodařilo se spojit se serverem. Zkontrolujte připojení.', {
                code: 'network',
            });
        }

        const bodyText = await response.text();
        let data = null;
        if (bodyText !== '') {
            try {
                data = JSON.parse(bodyText);
            } catch {
                throw new ApiError('Server vrátil neplatnou odpověď.', {
                    code: 'parse',
                    status: response.status,
                });
            }
        }

        if (!response.ok) {
            const message = typeof data?.error === 'string' && data.error !== ''
                ? data.error
                : `Server vrátil chybu ${response.status}.`;
            throw new ApiError(message, {
                code: response.status === 429 ? 'rate-limit' : 'http',
                status: response.status,
            });
        }

        if (data === null || typeof data !== 'object') {
            throw new ApiError('Server vrátil prázdnou odpověď.', {
                code: 'parse',
                status: response.status,
            });
        }

        return data;
    } finally {
        window.clearTimeout(timer);
        if (signal) {
            signal.removeEventListener('abort', forwardAbort);
        }
    }
}

/**
 * Předpověď pro souřadnice.
 *
 * @param {{lat: number, lon: number}} location
 * @param {{timeout?: number, signal?: AbortSignal}} [options]
 */
export function fetchForecast(location, options = {}) {
    return requestJson('/api/forecast', {
        ...options,
        params: {
            lat: location.lat,
            lon: location.lon,
        },
    });
}

/**
 * Vyhledání lokalit podle názvu.
 *
 * @param {string} query
 * @param {{timeout?: number, signal?: AbortSignal}} [options]
 */
export function searchLocations(query, options = {}) {
    return requestJson('/api/geocode', {
        ...options,
        params: { q: query },
    });
}

/**
 * Obecný JSON GET požadavek na vlastní API.
 *
 * @param {string} path Cesta v rámci aplikace, např. /api/history.
 * @param {Record<string, string|number>|null} params Query parametry.
 * @param {{timeout?: number, signal?: AbortSignal}} [options]
 */
export function fetchJson(path, params = null, options = {}) {
    return requestJson(path, { ...options, params });
}

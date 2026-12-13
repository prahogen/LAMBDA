/**
 * LAMBDA – úzký banner aktivních výstrah na dashboardu.
 *
 * Načítá /api/alerts až po vykreslení stránky, takže dashboard nečeká
 * na MeteoAlarm feed. Když výstrahy nejsou nebo feed selže, banner zůstane
 * skrytý a nic neruší zbytek stránky.
 */

import { fetchJson, appUrl } from './api.js';

function alertWord(count) {
    if (count === 1) {
        return 'výstraha';
    }
    if (count >= 2 && count <= 4) {
        return 'výstrahy';
    }

    return 'výstrah';
}

/**
 * @param {HTMLElement} root Prázdný kontejner [data-alerts-banner].
 */
export async function initAlertsBanner(root) {
    if (!root) {
        return;
    }

    let data;
    try {
        data = await fetchJson('/api/alerts', null, { timeout: 12000 });
    } catch {
        // Banner je doplněk: výpadek feedu nesmí zdržovat ani rušit dashboard.
        return;
    }

    const alerts = Array.isArray(data?.alerts) ? data.alerts : [];
    if (alerts.length === 0) {
        return;
    }

    const total = alerts.length;
    const firstTitle = String(alerts[0]?.title ?? '').trim();
    const more = total > 1 ? ` a ${total - 1} další` : '';

    const banner = document.createElement('section');
    banner.className = 'alert-banner alert-banner--dashboard';
    banner.setAttribute('role', 'status');

    const dot = document.createElement('span');
    dot.className = 'banner-dot';
    dot.setAttribute('aria-hidden', 'true');

    const text = document.createElement('span');
    text.className = 'banner-text';
    text.textContent = `Aktivních ${total} ${alertWord(total)}${firstTitle !== '' ? `: ${firstTitle}${more}` : ''}.`;

    const link = document.createElement('a');
    link.className = 'button';
    link.href = appUrl('/alerts');
    link.textContent = 'Výstrahy';

    banner.append(dot, text, link);
    root.replaceChildren(banner);
    root.hidden = false;
}

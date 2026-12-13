/**
 * LAMBDA – inicializace podle data-page na <body> (M3).
 *
 * Layout načítá tento modul v <head>, moduly se spouští až po parsování DOM.
 */

import { initDashboard } from './dashboard.js';
import { initHistory } from './history.js';
import { initMap } from './map.js';
import { initCompare } from './compare.js';
import { initAlerts } from './alerts.js';
import { initAlertsBanner } from './alerts-banner.js';

function init() {
    const page = document.body?.dataset.page ?? '';

    if (page === 'dashboard') {
        const root = document.querySelector('[data-dashboard]');
        if (root) {
            initDashboard(root);
        }

        const alertsBanner = document.querySelector('[data-alerts-banner]');
        if (alertsBanner) {
            initAlertsBanner(alertsBanner);
        }
    } else if (page === 'history') {
        const root = document.querySelector('[data-history]');
        if (root) {
            initHistory(root);
        }
    } else if (page === 'map') {
        const root = document.querySelector('[data-map]');
        if (root) {
            initMap(root);
        }
    } else if (page === 'compare') {
        const root = document.querySelector('[data-compare]');
        if (root) {
            initCompare(root);
        }
    } else if (page === 'alerts') {
        const root = document.querySelector('[data-alerts]');
        if (root) {
            initAlerts(root);
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}

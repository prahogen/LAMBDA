/**
 * LAMBDA – inicializace podle data-page na <body> (M3).
 *
 * Layout načítá tento modul v <head>, moduly se spouští až po parsování DOM.
 */

import { initDashboard } from './dashboard.js';

function init() {
    const page = document.body?.dataset.page ?? '';

    if (page === 'dashboard') {
        const root = document.querySelector('[data-dashboard]');
        if (root) {
            initDashboard(root);
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}

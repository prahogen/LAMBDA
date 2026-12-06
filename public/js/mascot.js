/**
 * LAMBDA – maskot Patch (protogen) jako průvodce aplikací.
 *
 * Pózy jsou statické PNG v public/img/mascot. Mapa vychází z WMO weather_code,
 * stejně jako ikony počasí, jen s vlastními klíči póz.
 */

import { appUrl } from './api.js';

const POSES = new Set(['jasno', 'mraky', 'dest', 'snih', 'bourka', 'noc']);

const POSE_LABELS = {
    jasno: 'jasno',
    mraky: 'mraky',
    dest: 'déšť',
    snih: 'sníh',
    bourka: 'bouřka',
    noc: 'noc',
};

/**
 * Pro číselný WMO kód zvolí pózu maskota.
 *
 * @param {number|string|null|undefined} weatherCode
 * @param {boolean} [isDay]
 * @returns {'jasno'|'mraky'|'dest'|'snih'|'bourka'|'noc'}
 */
export function mascotFor(weatherCode, isDay = true) {
    const code = Number(weatherCode);
    if (weatherCode === null || weatherCode === undefined || weatherCode === '' || !Number.isFinite(code)) {
        return 'mraky';
    }

    // V noci kódy jasna/ skoro jasna překlopíme na noční pózu.
    if (!isDay && (code === 0 || code === 1)) {
        return 'noc';
    }

    if (code === 0 || code === 1) {
        return 'jasno';
    }
    if (code === 2 || code === 3 || code === 45 || code === 48) {
        return 'mraky';
    }
    if ((code >= 51 && code <= 67) || (code >= 80 && code <= 82)) {
        return 'dest';
    }
    if ((code >= 71 && code <= 77) || code === 85 || code === 86) {
        return 'snih';
    }
    if (code >= 95 && code <= 99) {
        return 'bourka';
    }

    return 'mraky';
}

/**
 * Cesta k obrázku pózy. Respektuje případné umístění v podadresáři
 * přes data-base na <body>, stejně jako api.js.
 *
 * @param {string} pose
 * @returns {string}
 */
export function mascotSrc(pose) {
    const key = POSES.has(pose) ? pose : 'mraky';

    return appUrl(`/public/img/mascot/${key}.png`);
}

/**
 * Nastaví obrázku maskota src, český alt text a data-pose.
 *
 * @param {HTMLImageElement|null|undefined} el
 * @param {string} pose
 * @param {string} [label] Vlastní popis pózy; výchozí je český název pózy.
 */
export function setMascot(el, pose, label) {
    if (!el) {
        return;
    }

    const key = POSES.has(pose) ? pose : 'mraky';
    const custom = typeof label === 'string' ? label.trim() : '';
    const text = custom !== '' ? custom : POSE_LABELS[key];

    el.src = mascotSrc(key);
    el.alt = `Patch, maskot LAMBDA – ${text}`;
    el.dataset.pose = key;
}

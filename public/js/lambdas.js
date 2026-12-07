/* LAMBDA – animované lambdy (λ) v pozadí.
   Jemné, neklikací, respektují prefers-reduced-motion. */

const PALETTE = [
    'var(--color-accent, #6fd3e8)',
    'var(--color-accent-2, #8b8ad9)',
    'var(--color-text-dim, #7c8a9c)',
];

export function mountLambdas() {
    if (document.documentElement.dataset.lambdasMounted === '1') return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const wrap = document.createElement('div');
    wrap.className = 'lambda-field';
    wrap.setAttribute('aria-hidden', 'true');

    const w = Math.max(document.documentElement.clientWidth, window.innerWidth || 0);
    const h = Math.max(document.documentElement.clientHeight, window.innerHeight || 0);

    // Rozmístění do mřížky s náhodným posunem – lambdy se nehromadí na jednom místě.
    const cols = Math.max(4, Math.round(w / 190));
    const rows = Math.max(3, Math.round(h / 170));
    const cellW = w / cols;
    const cellH = h / rows;

    for (let row = 0; row < rows; row++) {
        for (let col = 0; col < cols; col++) {
            // Ne každá buňka – pole musí zůstat řídké.
            if (Math.random() < 0.35) continue;

            const span = document.createElement('span');
            span.className = 'lambda-glyph';
            span.textContent = 'λ';
            span.style.left = Math.round(col * cellW + Math.random() * cellW) + 'px';
            span.style.top = Math.round(row * cellH + Math.random() * cellH) + 'px';
            span.style.fontSize = Math.round(14 + Math.random() * 40) + 'px';
            span.style.color = PALETTE[Math.floor(Math.random() * PALETTE.length)];
            span.style.opacity = (0.05 + Math.random() * 0.1).toFixed(2);
            span.style.setProperty('--op', span.style.opacity);
            span.style.setProperty('--rot', (Math.random() * 50 - 25).toFixed(1) + 'deg');
            span.style.setProperty('--dx', (Math.random() * 46 - 23).toFixed(0) + 'px');
            span.style.setProperty('--dy', (Math.random() * 46 - 23).toFixed(0) + 'px');
            span.style.animationDuration = (9 + Math.random() * 10).toFixed(1) + 's';
            span.style.animationDelay = '-' + (Math.random() * 12).toFixed(1) + 's';
            wrap.appendChild(span);
        }
    }

    document.body.appendChild(wrap);
    document.documentElement.dataset.lambdasMounted = '1';
}

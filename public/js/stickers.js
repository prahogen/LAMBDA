/* LAMBDA – dekorativní nálepky (stickers) rozmístěné náhodně po stránce.
   Nepřekážejí ovládání (pointer-events: none, z-index vzadu). */
export function mountStickers() {
    if (document.documentElement.dataset.stickersMounted === '1') return;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const stickers = [
        'sticker_1',   'sticker_3',   'sticker_4',   'sticker_6',
        'sticker_7',   'sticker_8',   'sticker_9',   'sticker_10',
        'sticker_11',  'sticker_12',  'sticker_15',  'sticker_17',
        'sticker_18',  'sticker_22',  'sticker_23',  'sticker_24',
        'sticker_26',
    ];
    const base = (document.body.dataset.base ?? '/') + 'public/img/stickers/';

    // Náhodný subset (ne všechny najednou, ať to není přeplněné)
    const count = Math.floor(Math.random() * 6) + 4; // 4–9 nálepek
    const picked = stickers.sort(() => 0.5 - Math.random()).slice(0, count);

    const wrap = document.createElement('div');
    wrap.className = 'stickers-layer';
    wrap.setAttribute('aria-hidden', 'true');

    const w = Math.max(document.documentElement.clientWidth, window.innerWidth || 0);
    const h = Math.max(document.documentElement.clientHeight, window.innerHeight || 0);

    picked.forEach((name, i) => {
        const img = document.createElement('img');
        img.src = base + name + '.png';
        img.alt = '';
        img.decoding = 'async';
        img.loading = 'lazy';
        img.className = 'sticker';
        img.style.left = Math.floor(Math.random() * Math.max(0, w - 260)) + 'px';
        img.style.top = Math.floor(Math.random() * Math.max(0, h - 260)) + 'px';
        img.style.width = (Math.floor(Math.random() * 60) + 40) + 'px';
        const rot = Math.floor(Math.random() * 40) - 20;
        const dx = (Math.random() * 40 - 20) + 'px';
        const dy = (Math.random() * 40 - 20) + 'px';
        img.style.setProperty('--r', rot + 'deg');
        img.style.setProperty('--dx', dx);
        img.style.setProperty('--dy', dy);
        img.style.transform = 'rotate(' + rot + 'deg)';
        img.style.opacity = (Math.random() * 0.25 + 0.1).toFixed(2);
        img.style.animationDelay = (Math.random() * 6).toFixed(1) + 's';
        wrap.appendChild(img);
    });

    document.body.appendChild(wrap);
    document.documentElement.dataset.stickersMounted = '1';
}

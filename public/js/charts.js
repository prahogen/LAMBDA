/**
 * LAMBDA – vlastní grafy na základě canvasu (M4).
 *
 * Žádná externí knihovna. Barvy jsou čteny z CSS proměnných,
 * tooltip je běžný DIV nad plátnem a velikost se přepočítá při resize.
 *
 * @module
 */

import { formatTemperature, formatPrecipitation } from './format.js';

const DEFAULT_HEIGHT = 260;
const MAX_X_LABELS = 7;
const HOVER_TOLERANCE_PX = 56;
const TOOLTIP_ID = 'lambda-chart-tooltip';

const instances = new Map(); // canvas => { observer, removeListeners }
let tooltipEl = null;
let rafId = 0;

/**
 * Převede barvu (případně CSS proměnnou) na použitelné CSS hodnotě.
 */
function resolveColor(color) {
    if (typeof color !== 'string' || color.trim() === '') {
        return '#6fd3e8';
    }
    const match = color.trim().match(/^var\(--([\w-]+)\)$/);
    if (match) {
        const computed = window
            .getComputedStyle(document.documentElement)
            .getPropertyValue('--' + match[1])
            .trim();
        if (computed !== '') {
            return computed;
        }
    }
    return color.trim();
}

function withAlpha(color, alpha) {
    const hex = color.match(/^#([\da-f]{3})([\da-f]{3})?$/i);
    if (hex) {
        let body = hex[1];
        if (hex[2] !== undefined) {
            body = hex[1] + hex[2];
        }
        const a = Math.round(Math.max(0, Math.min(1, alpha)) * 255)
            .toString(16)
            .padStart(2, '0');
        return `#${body}${a}`;
    }
    return color;
}

function ensureTooltip() {
    if (tooltipEl) {
        return tooltipEl;
    }
    tooltipEl = document.createElement('div');
    tooltipEl.id = TOOLTIP_ID;
    tooltipEl.className = 'chart-tooltip';
    tooltipEl.style.position = 'fixed';
    tooltipEl.style.pointerEvents = 'none';
    tooltipEl.style.opacity = '0';
    tooltipEl.style.zIndex = '100';
    document.body.appendChild(tooltipEl);
    return tooltipEl;
}

function hideTooltip() {
    window.cancelAnimationFrame(rafId);
    if (tooltipEl) {
        tooltipEl.style.opacity = '0';
    }
}

/**
 * @param {{label: string, value: number|null, unit?: string}} point
 */
function defaultTooltipText(point) {
    if (point.value === null || point.value === undefined || !Number.isFinite(point.value)) {
        return '—';
    }
    const formatted = new Intl.NumberFormat('cs-CZ', {
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    }).format(point.value);
    return point.unit ? `${formatted} ${point.unit}` : formatted;
}

function formatTimeLabel(text, range) {
    const parts = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(text));
    if (!parts) {
        return String(text);
    }
    if (range === '24h') {
        return `${parts[4]}:${parts[5]}`;
    }
    return `${parts[3]}. ${parts[2]}.`;
}

function formatFullTimeLabel(text) {
    const parts = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(text));
    if (!parts) {
        return String(text);
    }
    return `${parts[3]}. ${parts[2]}. ${parts[4]}:${parts[5]}`;
}

function niceTicks(min, max, count = 5) {
    if (!Number.isFinite(min) || !Number.isFinite(max)) {
        return [];
    }
    if (min === max) {
        min -= 1;
        max += 1;
    }
    const rawStep = (max - min) / (count - 1);
    const magnitude = Math.pow(10, Math.floor(Math.log10(rawStep)));
    let step = rawStep / magnitude;
    if (step > 5) {
        step = 10;
    } else if (step > 2) {
        step = 5;
    } else if (step > 1) {
        step = 2;
    } else {
        step = 1;
    }
    step *= magnitude;
    const floorMin = Math.floor(min / step) * step;
    const ceilMax = Math.ceil(max / step) * step;
    const ticks = [];
    for (let value = floorMin; value <= ceilMax + step / 2; value += step) {
        ticks.push(value);
    }
    return ticks;
}

function drawEmpty(ctx, width, height, color) {
    ctx.fillStyle = color;
    ctx.font = '12px "DM Mono", ui-monospace, monospace';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('Nejsou k dispozici žádná data.', width / 2, height / 2);
}

/**
 * Vykreslí jeden snímek grafu.
 */
function drawChart(ctx, width, height, series, options) {
    const range = options.range || '24h';
    const padding = { left: 60, right: 22, top: 22, bottom: 30 };
    const innerWidth = width - padding.left - padding.right;
    const innerHeight = height - padding.top - padding.bottom;
    const bottom = height - padding.bottom;
    const left = padding.left;
    const right = width - padding.right;

    ctx.clearRect(0, 0, width, height);

    const lineColor = withAlpha(resolveColor('--color-line'), 0.22);
    const muted = resolveColor('--color-muted');
    const surface = resolveColor('--color-surface') || '#0b2230';

    const pointsBySeries = series.map((entry) =>
        entry.data.map((point, index) => ({
            index,
            t: point.t,
            value: point.value,
        })).filter((point) => point.value !== null && point.value !== undefined && Number.isFinite(point.value))
    );

    if (pointsBySeries.every((points) => points.length === 0)) {
        drawEmpty(ctx, width, height, muted);
        return { left, innerWidth, bottom, n: 0 };
    }

    let yMin = Infinity;
    let yMax = -Infinity;
    for (const points of pointsBySeries) {
        for (const point of points) {
            yMin = Math.min(yMin, point.value);
            yMax = Math.max(yMax, point.value);
        }
    }
    const span = yMax - yMin;
    const pad = span === 0 ? 1 : span * 0.1;
    yMin -= pad;
    yMax += pad;

    const yValue = (value) => bottom - ((value - yMin) / (yMax - yMin)) * innerHeight;

    // Vodorovná mřížka a popisky Y.
    const ticks = niceTicks(yMin, yMax);
    ctx.beginPath();
    for (const tick of ticks) {
        const y = yValue(tick);
        ctx.moveTo(left, y);
        ctx.lineTo(right, y);
    }
    ctx.strokeStyle = lineColor;
    ctx.lineWidth = 1;
    ctx.stroke();

    ctx.fillStyle = muted;
    ctx.font = '11px "DM Mono", ui-monospace, SFMono-Regular, monospace';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    const numberFormat = new Intl.NumberFormat('cs-CZ', {
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    });
    for (const tick of ticks) {
        const y = yValue(tick);
        ctx.fillText(numberFormat.format(tick), left - 10, y);
    }

    // Čáry jednotlivých řad.
    const baseLength = Math.max(1, (series[0] ?? { data: [] }).data.length);
    const xOf = (index) => left + (index / Math.max(1, baseLength - 1)) * innerWidth;

    for (let s = 0; s < series.length; s++) {
        const color = resolveColor(series[s].color ?? '#6fd3e8');
        const points = pointsBySeries[s];
        if (points.length === 0) {
            continue;
        }

        ctx.beginPath();
        ctx.strokeStyle = color;
        ctx.lineWidth = 2;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        let prevIndex = -2;
        for (const point of points) {
            const x = xOf(point.index);
            const y = yValue(point.value);
            if (point.index !== prevIndex + 1) {
                if (prevIndex >= 0) {
                    ctx.stroke();
                }
                ctx.beginPath();
                ctx.strokeStyle = color;
                ctx.lineWidth = 2;
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
                ctx.moveTo(x, y);
            } else {
                ctx.lineTo(x, y);
            }
            prevIndex = point.index;
        }
        if (prevIndex >= 0) {
            ctx.stroke();
        }

        // Body datových bodů.
        ctx.fillStyle = surface;
        for (const point of points) {
            const x = xOf(point.index);
            const y = yValue(point.value);
            ctx.beginPath();
            ctx.arc(x, y, 3, 0, 2 * Math.PI);
            ctx.fill();
            ctx.strokeStyle = color;
            ctx.lineWidth = 1.5;
            ctx.stroke();
        }
    }

    // Popisky X.
    const step = Math.max(1, Math.floor((baseLength - 1) / (MAX_X_LABELS - 1)));
    ctx.fillStyle = muted;
    ctx.font = '11px "DM Mono", ui-monospace, SFMono-Regular, monospace';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    for (let i = 0; i < baseLength; i += step) {
        const x = xOf(i);
        const label = options.xFormatter
            ? options.xFormatter((series[0] ?? { data: [] }).data[i]?.t, range)
            : formatTimeLabel((series[0] ?? { data: [] }).data[i]?.t, range);
        ctx.fillText(label, x, bottom + 6);
    }

    return { left, innerWidth, bottom, n: baseLength };
}

/**
 * Sestrojí HTML tooltipu pro daný index datového bodu.
 */
function buildTooltip(series, index, options, xValue) {
    const tip = ensureTooltip();
    tip.replaceChildren();

    const head = document.createElement('div');
    head.className = 'chart-tooltip-head';
    const timeFormatter = options.timeFormatter ?? formatFullTimeLabel;
    head.textContent = timeFormatter(xValue, rangeOf(options));
    tip.append(head);

    const valueFormatter = options.valueFormatter ?? defaultTooltipText;
    for (const entry of series) {
        const point = entry.data[index];
        const value = point ? point.value : null;
        const row = document.createElement('div');
        row.className = 'chart-tooltip-row';

        const dot = document.createElement('span');
        dot.className = 'chart-tooltip-dot';
        dot.textContent = '●';
        dot.style.color = resolveColor(entry.color ?? '#6fd3e8');

        const label = document.createElement('span');
        label.className = 'chart-tooltip-label';
        label.textContent = entry.label;

        const valueNode = document.createElement('span');
        valueNode.className = 'chart-tooltip-value';
        valueNode.textContent = valueFormatter({ label: entry.label, value, unit: entry.unit });

        row.append(dot, label, valueNode);
        tip.append(row);
    }

    return tip;
}

function rangeOf(options) {
    return options.range || '24h';
}

/**
 * Vytvoří a nastaví obsluhu myši nad plátnem (tooltip).
 * Vrací funkce `remove` a `hide`.
 */
function attachPointerEvents(canvas, series, options) {
    const moveHandler = (event) => {
        window.cancelAnimationFrame(rafId);
        rafId = window.requestAnimationFrame(() => {
            const rect = canvas.getBoundingClientRect();
            const state = drawChartState.get(canvas);
            if (!state) {
                hideTooltip();
                return;
            }
            const { left, innerWidth, bottom, n } = state;
            const paddingTop = 22;
            const mouseX = event.clientX - rect.left;
            const mouseY = event.clientY - rect.top;

            if (
                n === 0 ||
                mouseX < left - HOVER_TOLERANCE_PX ||
                mouseX > left + innerWidth + HOVER_TOLERANCE_PX ||
                mouseY < paddingTop - 20 ||
                mouseY > bottom + 20
            ) {
                hideTooltip();
                return;
            }

            const index = Math.max(0, Math.min(n - 1, Math.round(((mouseX - left) / innerWidth) * (n - 1))));
            const x = state.left + (index / Math.max(1, n - 1)) * state.innerWidth;
            if (Math.abs(x - mouseX) > HOVER_TOLERANCE_PX) {
                hideTooltip();
                return;
            }

            const baseSeries = series[0] ?? { data: [] };
            const xValue = baseSeries.data[index]?.t ?? '';
            const tip = buildTooltip(series, index, options, xValue);
            const tipRect = tip.getBoundingClientRect();

            let tipLeft = rect.left + x;
            let tipTop = rect.top + mouseY - tipRect.height - 10;
            if (tipTop < 8) {
                tipTop = rect.top + mouseY + 14;
            }
            tipLeft = Math.max(8, Math.min(tipLeft, window.innerWidth - tipRect.width - 8));
            tipTop = Math.max(8, Math.min(tipTop, window.innerHeight - tipRect.height - 8));

            tip.style.left = `${tipLeft}px`;
            tip.style.top = `${tipTop}px`;
            tip.style.opacity = '1';
        });
    };

    const leaveHandler = () => hideTooltip();

    canvas.addEventListener('mousemove', moveHandler);
    canvas.addEventListener('mouseleave', leaveHandler);

    return {
        remove() {
            canvas.removeEventListener('mousemove', moveHandler);
            canvas.removeEventListener('mouseleave', leaveHandler);
            window.cancelAnimationFrame(rafId);
            hideTooltip();
        },
        hide: hideTooltip,
    };
}

const drawChartState = new Map(); // canvas => { left, innerWidth, bottom, n }

/**
 * Vykreslí graf počasí na plátno.
 *
 * @param {HTMLCanvasElement} canvas Plátno.
 * @param {Array<{label: string, data: Array<{t: string|number, value: number|null}>, color?: string, unit?: string}>} series
 * @param {{range?: string, height?: number, xFormatter?: (t: string|number, range: string) => string, timeFormatter?: (t: string|number, range: string) => string, valueFormatter?: (point: {label: string, value: number|null, unit?: string}) => string}} [options]
 */
export function renderWeatherChart(canvas, series, options = {}) {
    stopChart(canvas);

    const height = Math.max(120, Number(options.height) || DEFAULT_HEIGHT);
    const parent = canvas.parentElement ?? document.body;

    const draw = () => {
        const rect = parent.getBoundingClientRect();
        const width = Math.max(1, Math.floor(rect.width));
        const dpr = Math.max(1, window.devicePixelRatio || 1);

        canvas.style.width = `${width}px`;
        canvas.style.height = `${height}px`;
        canvas.width = width * dpr;
        canvas.height = height * dpr;

        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);

        const state = drawChart(ctx, width, height, series, options);
        drawChartState.set(canvas, state);
    };

    draw();

    const observer = new ResizeObserver(draw);
    observer.observe(parent);

    const listeners = attachPointerEvents(canvas, series, options);
    instances.set(canvas, { observer, removeListeners: listeners.remove });
}

function stopChart(canvas) {
    const instance = instances.get(canvas);
    if (instance) {
        if (instance.observer) {
            instance.observer.disconnect();
        }
        if (typeof instance.removeListeners === 'function') {
            instance.removeListeners();
        }
        instances.delete(canvas);
    }
    drawChartState.delete(canvas);
    hideTooltip();
}

/**
 * Ukončí všechny běžící instance grafů (při odstraňování z DOM).
 */
export function stopAllCharts() {
    for (const canvas of Array.from(instances.keys())) {
        stopChart(canvas);
    }
}

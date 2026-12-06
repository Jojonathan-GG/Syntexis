<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Full-bleed field of digits that resolves into a bar chart, one row of which
 * settles in rust — the insight the noise was hiding.
 *
 * It is the hero's background, not a decoration inside it: the product's whole
 * claim is that it finds structure in a mess, so the mess is what you land on.
 */
const props = defineProps({
    /** Draw light-on-dark (the hero is the app's inverted surface). */
    onDark: { type: Boolean, default: true },
});

const canvas = ref(null);
const host = ref(null);

const DURATION_MS = 3000;
const CELL_W = 30;
const CELL_H = 34;
const FONT_SIZE = 17;

let frame = 0;
let startedAt = 0;
let stopped = false;
let observer = null;
let ctx = null;
let cols = 0;
let rows = 0;
let cells = [];

/** Rising silhouette in fractions of the chart's height, left to right. */
const SILHOUETTE = [
    0.14, 0.18, 0.18, 0.26, 0.22, 0.31, 0.27, 0.38, 0.33, 0.45, 0.4, 0.53, 0.46, 0.62,
    0.55, 0.71, 0.63, 0.79, 0.7, 0.86, 0.76, 0.93, 0.82, 0.97, 0.88, 1, 1, 1,
];

/** Fraction from the bottom where the highlighted insight row sits. */
const INSIGHT_AT = 0.44;

const scramble = () => String(Math.floor(Math.random() * 10));

/**
 * Read the Ledger tokens off the canvas so light and dark agree.
 *
 * @returns {{ ink: string, noise: string, accent: string }}
 */
const readTokens = () => {
    const styles = getComputedStyle(canvas.value);
    const read = (name, fallback) => styles.getPropertyValue(name).trim() || fallback;

    // On the inverted hero, the "ink" is the page background colour.
    return {
        ink: props.onDark ? read('--background', '#fafaf8') : read('--foreground', '#14161a'),
        noise: props.onDark ? read('--background', '#fafaf8') : read('--foreground', '#14161a'),
        accent: read('--accent', '#d6462f'),
    };
};

/**
 * Rebuild the digit grid for the current canvas size. The chart occupies the
 * right of the field, so the left stays quiet under the headline.
 *
 * @returns {void}
 */
const buildCells = () => {
    cells = [];

    const chartFrom = Math.floor(cols * (window.innerWidth < 640 ? 0.52 : 0.42));
    const chartCols = Math.max(1, cols - chartFrom);

    for (let row = 0; row < rows; row += 1) {
        const line = [];
        const fromBottom = (rows - 1 - row) / Math.max(1, rows - 1);

        for (let col = 0; col < cols; col += 1) {
            const inChart = col >= chartFrom;
            let filled = false;
            let height = 0;

            if (inChart) {
                const index = Math.floor(((col - chartFrom) / chartCols) * SILHOUETTE.length);

                height = SILHOUETTE[Math.min(SILHOUETTE.length - 1, index)];
                filled = fromBottom <= height;
            }

            line.push({
                filled,
                height,
                fromBottom,
                // Bars rise left to right; within a bar, from the base up.
                order: inChart
                    ? ((col - chartFrom) / chartCols) * 0.62 + fromBottom * 0.38
                    : 1,
                insight: filled && Math.abs(fromBottom - INSIGHT_AT) < 0.035,
            });
        }

        cells.push(line);
    }
};

const easeOut = (t) => 1 - (1 - t) ** 3;

/**
 * @param {number} progress 0 → pure noise, 1 → settled structure
 * @param {{ ink: string, noise: string, accent: string }} tokens
 * @returns {void}
 */
const draw = (progress, tokens) => {
    if (!ctx) {
        return;
    }

    ctx.clearRect(0, 0, cols * CELL_W, rows * CELL_H);
    ctx.font = `500 ${FONT_SIZE}px 'JetBrains Mono', ui-monospace, monospace`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    for (let row = 0; row < rows; row += 1) {
        for (let col = 0; col < cols; col += 1) {
            const cell = cells[row][col];
            const x = col * CELL_W + CELL_W / 2;
            const y = row * CELL_H + CELL_H / 2;

            if (!cell.filled) {
                // Unstructured digits: dense at first, then they clear out.
                const opacity = 0.16 * (1 - progress * 1.5);

                if (opacity > 0.008) {
                    ctx.globalAlpha = opacity;
                    ctx.fillStyle = tokens.noise;
                    ctx.fillText(scramble(), x, y);
                }

                continue;
            }

            const local = Math.min(1, Math.max(0, (progress - cell.order * 0.5) / 0.5));

            if (local < 1) {
                ctx.globalAlpha = 0.2 + local * 0.45;
                ctx.fillStyle = cell.insight ? tokens.accent : tokens.ink;
                ctx.fillText(scramble(), x, y);

                continue;
            }

            ctx.globalAlpha = cell.insight ? 0.95 : 0.62;
            ctx.fillStyle = cell.insight ? tokens.accent : tokens.ink;
            ctx.fillText(scramble(), x, y);
        }
    }

    ctx.globalAlpha = 1;
};

/**
 * @param {number} timestamp
 * @returns {void}
 */
const tick = (timestamp) => {
    if (stopped || !canvas.value) {
        return;
    }

    const progress = Math.min(1, (timestamp - startedAt) / DURATION_MS);

    draw(easeOut(progress), readTokens());

    if (progress < 1) {
        frame = requestAnimationFrame(tick);
    }
};

/**
 * Fit the backing store to the host element at device resolution.
 *
 * @returns {void}
 */
const resize = () => {
    const element = canvas.value;
    const box = host.value;

    if (!element || !box) {
        return;
    }

    const ratio = window.devicePixelRatio || 1;
    const width = Math.max(1, box.clientWidth);
    const height = Math.max(1, box.clientHeight);

    cols = Math.ceil(width / CELL_W);
    rows = Math.ceil(height / CELL_H);

    element.width = cols * CELL_W * ratio;
    element.height = rows * CELL_H * ratio;
    element.style.width = `${cols * CELL_W}px`;
    element.style.height = `${rows * CELL_H}px`;

    ctx = element.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);

    buildCells();
};

/**
 * @returns {void}
 */
const run = () => {
    resize();

    if (!ctx) {
        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        draw(1, readTokens());

        return;
    }

    stopped = false;
    startedAt = performance.now();
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(tick);
};

/** @returns {void} */
const handleVisibility = () => {
    if (document.hidden) {
        cancelAnimationFrame(frame);
        stopped = true;

        return;
    }

    // Resume from the settled state rather than replaying the noise.
    draw(1, readTokens());
};

onMounted(() => {
    run();

    observer = new ResizeObserver(() => {
        if (stopped) {
            resize();
            draw(1, readTokens());
        }
    });

    if (host.value) {
        observer.observe(host.value);
    }

    document.addEventListener('visibilitychange', handleVisibility);
});

onBeforeUnmount(() => {
    stopped = true;
    cancelAnimationFrame(frame);
    observer?.disconnect();
    document.removeEventListener('visibilitychange', handleVisibility);
});
</script>

<template>
    <div ref="host" class="hero-field pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <canvas ref="canvas" class="absolute top-0 left-0 block opacity-90" />
    </div>
</template>

<style scoped>
/* Let the digit field dissolve into the page instead of ending on a hard edge. */
.hero-field {
    mask-image: linear-gradient(180deg, black 0%, black 74%, transparent 100%);
}

/* Phones have no room beside the copy, so the field drops to a watermark. */
@media (max-width: 639px) {
    .hero-field canvas {
        opacity: 0.42;
    }
}
</style>

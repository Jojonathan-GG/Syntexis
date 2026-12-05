<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * A field of randomized digits that coalesces into a structured chart, then
 * settles into one highlighted row — the insight the noise was hiding.
 *
 * The whole sequence is one orchestrated moment on mount. It never loops, so
 * the page's attention budget is spent in exactly one place.
 */
const canvas = ref(null);

const COLUMNS = 26;
const ROWS = 11;
const CELL_W = 20;
const CELL_H = 22;
const FONT_SIZE = 13;
const DURATION_MS = 2600;

/** Rising silhouette; values are bar heights in rows, bottom-anchored. */
const BAR_HEIGHTS = [
    2, 3, 3, 4, 3, 5, 4, 6, 5, 7, 6, 8, 7, 9, 8, 10, 9, 10, 9, 11, 10, 11, 10, 11, 11, 11,
];

/** The row that ends up carrying the insight, measured from the bottom. */
const INSIGHT_ROW = 7;

let frame = 0;
let startedAt = 0;
let stopped = false;

/** @type {Array<Array<{on: boolean, row: number, col: number, order: number}>>} */
let cells = [];

const scramble = () => String(Math.floor(Math.random() * 10));

/**
 * Build the cell grid: a cell is "on" when it sits inside a bar's height.
 *
 * @returns {void}
 */
const buildCells = () => {
    cells = [];

    for (let row = ROWS - 1; row >= 0; row -= 1) {
        const line = [];
        const fromBottom = ROWS - 1 - row;

        for (let col = 0; col < COLUMNS; col += 1) {
            const barHeight = BAR_HEIGHTS[col] ?? 0;
            const on = fromBottom < barHeight;

            line.push({
                on,
                row,
                col,
                // Bars grow left to right, and within a bar from the base up.
                order: (col / COLUMNS) * 0.62 + (fromBottom / ROWS) * 0.38,
            });
        }

        cells.push(line);
    }
};

const easeOut = (t) => 1 - (1 - t) ** 3;

/**
 * Read the theme's colors off the canvas so light and dark both render from
 * the same Ledger tokens as the rest of the page.
 *
 * @returns {{ ink: string, noise: string, accent: string }}
 */
const readTokens = () => {
    const styles = getComputedStyle(canvas.value);
    const read = (name, fallback) => styles.getPropertyValue(name).trim() || fallback;

    return {
        ink: read('--foreground', '#14161a'),
        noise: read('--muted-foreground', '#8a8781'),
        accent: read('--accent', '#d6462f'),
    };
};

/**
 * @param {CanvasRenderingContext2D} ctx
 * @param {number} progress 0 → scrambling, 1 → fully settled
 * @param {{ ink: string, noise: string, accent: string }} tokens
 * @returns {void}
 */
const draw = (ctx, progress, tokens) => {
    ctx.clearRect(0, 0, ctx.canvas.width, ctx.canvas.height);
    ctx.font = `500 ${FONT_SIZE}px 'JetBrains Mono', ui-monospace, monospace`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    for (const line of cells) {
        for (const cell of line) {
            const x = cell.col * CELL_W + CELL_W / 2;
            const y = cell.row * CELL_H + CELL_H / 2;

            if (!cell.on) {
                // Noise fades away as the structure appears.
                const opacity = Math.max(0, 0.32 * (1 - progress * 1.6));

                if (opacity > 0.01) {
                    ctx.fillStyle = tokens.noise;
                    ctx.globalAlpha = opacity;
                    ctx.fillText(scramble(), x, y);
                }

                continue;
            }

            // Each cell settles once the sweep passes its position.
            const local = Math.min(1, Math.max(0, (progress - cell.order * 0.55) / 0.45));
            const inInsightRow = ROWS - 1 - cell.row === INSIGHT_ROW;

            if (local < 1) {
                ctx.globalAlpha = 0.35 + local * 0.5;
                ctx.fillStyle = inInsightRow ? tokens.accent : tokens.ink;
                ctx.fillText(scramble(), x, y);

                continue;
            }

            ctx.globalAlpha = inInsightRow ? 1 : 0.82;
            ctx.fillStyle = inInsightRow ? tokens.accent : tokens.ink;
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

    const ctx = canvas.value.getContext('2d');
    const elapsed = timestamp - startedAt;
    const progress = Math.min(1, elapsed / DURATION_MS);

    draw(ctx, easeOut(progress), readTokens());

    if (progress < 1) {
        frame = requestAnimationFrame(tick);
    }
};

/**
 * Size the backing store for the current device pixel ratio, then run.
 *
 * @returns {void}
 */
const start = () => {
    const element = canvas.value;

    if (!element) {
        return;
    }

    const ratio = window.devicePixelRatio || 1;
    const width = COLUMNS * CELL_W;
    const height = ROWS * CELL_H;

    element.width = width * ratio;
    element.height = height * ratio;
    element.style.width = `${width}px`;
    element.style.height = `${height}px`;

    const ctx = element.getContext('2d');
    ctx.scale(ratio, ratio);

    buildCells();

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        draw(ctx, 1, readTokens());

        return;
    }

    startedAt = performance.now();
    frame = requestAnimationFrame(tick);
};

/** @returns {void} */
const handleVisibility = () => {
    if (document.hidden) {
        cancelAnimationFrame(frame);
        stopped = true;
    }
};

onMounted(() => {
    start();
    document.addEventListener('visibilitychange', handleVisibility);
});

onBeforeUnmount(() => {
    stopped = true;
    cancelAnimationFrame(frame);
    document.removeEventListener('visibilitychange', handleVisibility);
});
</script>

<template>
    <div class="relative">
        <canvas
            ref="canvas"
            class="block h-auto max-w-full"
            role="img"
            aria-label="Randomized data resolving into a rising chart with one insight highlighted"
        />

        <!-- The payoff line, in the same rust as the highlighted row. -->
        <div
            class="pointer-events-none absolute -right-2 bottom-6 hidden items-center gap-2 rounded-md border border-border bg-card px-2.5 py-1.5 shadow-sm sm:flex"
        >
            <span class="size-1.5 rounded-full bg-accent" aria-hidden="true" />
            <span class="font-mono text-[11px] font-semibold tracking-[-0.01em] text-foreground">
                1 insight
            </span>
        </div>
    </div>
</template>

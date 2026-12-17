/**
 * Layout math for the digit-slab stack: how many digits one layer plane
 * holds, where they sit, and how their brightness varies.
 *
 * Pure module — no Three.js — so the geometry of a layer is testable
 * without WebGL.
 */

/** Layers visible in the stack at any time. */
export const LAYER_COUNT = 10;

/** Vertical distance between layer slots, in world units. */
export const LAYER_SPACING = 0.55;

/** Digit probability at the left edge of the field (just right of the quiet ground). */
const DENSITY_START = 0.35;

/** Digit probability at the right edge of the field. */
const DENSITY_END = 0.95;

/** Bounds of the per-digit brightness multiplier. */
const TINT_MIN = 0.55;
const TINT_MAX = 0.85;

/**
 * Build the digit instances for one layer plane.
 *
 * @param {{ columns: number, rows: number, sparseFrom: number, densityBoost: number }} options
 *   columns: digit columns across the plane; rows: digit rows along depth.
 *   sparseFrom: fraction (0–1) of columns at which the field begins (columns
 *   before it are empty — the quiet ground under the headline). densityBoost:
 *   per-layer multiplier on the density ramp, 1 for a full layer.
 * @returns {Array<{ col: number, row: number, glyphIndex: number, tint: number }>}
 *   One entry per rendered digit; `glyphIndex` is 0–9, `tint` a 0.55–0.85
 *   multiplier for the layer's per-layer base tint.
 */
export function buildLayerInstances({ columns, rows, sparseFrom, densityBoost = 1 }) {
    const instances = [];
    const firstCol = Math.floor(columns * sparseFrom);
    const span = Math.max(1, columns - firstCol);

    for (let col = firstCol; col < columns; col += 1) {
        const progress = (col - firstCol) / (span - 1 || 1);
        const density = Math.min(1, (DENSITY_START + (DENSITY_END - DENSITY_START) * progress) * densityBoost);

        for (let row = 0; row < rows; row += 1) {
            if (Math.random() > density) {
                continue;
            }

            instances.push({
                col,
                row,
                glyphIndex: Math.floor(Math.random() * 10),
                tint: TINT_MIN + Math.random() * (TINT_MAX - TINT_MIN),
            });
        }
    }

    return instances;
}

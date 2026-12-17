import { describe, expect, it, vi } from 'vitest';
import { buildLayerInstances } from '../layerLayout.js';

describe('buildLayerInstances', () => {
    it('keeps the left ground quiet', () => {
        const instances = buildLayerInstances({ columns: 60, rows: 8, sparseFrom: 0.4 });

        expect(instances.length).toBeGreaterThan(0);
        expect(instances.every((instance) => instance.col >= 24)).toBe(true);
    });

    it('ramps digit density toward the right', () => {
        // Deterministic randomness: same seed for both halves' comparison.
        vi.spyOn(Math, 'random').mockReturnValue(0.5);

        try {
            const instances = buildLayerInstances({ columns: 60, rows: 8, sparseFrom: 0.4 });

            const left = instances.filter((instance) => instance.col < 42);
            const right = instances.filter((instance) => instance.col >= 42);

            // Left half has 18 available columns, right half 18 (42–59).
            const leftDensity = left.length / (18 * 8);
            const rightDensity = right.length / (18 * 8);

            expect(rightDensity).toBeGreaterThan(leftDensity);
        } finally {
            vi.restoreAllMocks();
        }
    });

    it('assigns valid glyph indices and tints', () => {
        const instances = buildLayerInstances({ columns: 60, rows: 8, sparseFrom: 0.4 });

        expect(instances.every((instance) => Number.isInteger(instance.glyphIndex))).toBe(true);
        expect(instances.every((instance) => instance.glyphIndex >= 0 && instance.glyphIndex <= 9)).toBe(true);
        expect(instances.every((instance) => instance.tint >= 0.55 && instance.tint <= 0.85)).toBe(true);
    });

    it('scales with the grid', () => {
        const wide = buildLayerInstances({ columns: 30, rows: 6, sparseFrom: 0.4 });

        expect(wide.every((instance) => instance.col >= 0 && instance.col < 30)).toBe(true);
        expect(wide.every((instance) => instance.row >= 0 && instance.row < 6)).toBe(true);

        const narrow = buildLayerInstances({ columns: 10, rows: 4, sparseFrom: 0.4 });

        expect(narrow.length).toBeGreaterThan(0);
   });
});

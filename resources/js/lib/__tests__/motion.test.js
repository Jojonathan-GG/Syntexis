import { describe, expect, it } from 'vitest';
import { countAt, easeOutCubic } from '../motion';

describe('easeOutCubic', () => {
    it('starts at 0, passes 0.875 at the midpoint and ends at 1', () => {
        expect(easeOutCubic(0)).toBe(0);
        expect(easeOutCubic(0.5)).toBeCloseTo(0.875);
        expect(easeOutCubic(1)).toBe(1);
    });
});

describe('countAt', () => {
    it('is 0 at the start and the exact target at the end', () => {
        expect(countAt(19, 0, 900)).toBe(0);
        expect(countAt(19, 900, 900)).toBe(19);
        expect(countAt(19, 5000, 900)).toBe(19);
    });

    it('never overshoots the target', () => {
        for (let elapsed = 0; elapsed <= 1200; elapsed += 50) {
            expect(countAt(29, elapsed, 900)).toBeLessThanOrEqual(29);
        }
    });
});

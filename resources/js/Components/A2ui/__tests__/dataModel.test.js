import { describe, expect, it } from 'vitest';
import { applyPatch, getPointer, setPointer } from '../dataModel.js';

describe('dataModel', () => {
    it('reads a pointer through array indices', () => {
        const model = { n1: { alerts: [{ status: 'open' }] } };
        expect(getPointer(model, '/n1/alerts/0/status')).toBe('open');
    });

    it('returns undefined for a missing pointer instead of throwing', () => {
        expect(getPointer({}, '/nope/deeper')).toBeUndefined();
        expect(getPointer({ n1: [] }, '/n1/3/status')).toBeUndefined();
    });

    it('writes a nested value', () => {
        const model = { n1: { alerts: [{ status: 'open' }] } };
        setPointer(model, '/n1/alerts/0/status', 'acknowledged');
        expect(model.n1.alerts[0].status).toBe('acknowledged');
    });

    it('applies a patch map in one call', () => {
        const model = { n1: { alerts: [{ status: 'open' }, { status: 'open' }] } };
        applyPatch(model, {
            '/n1/alerts/0/status': 'acknowledged',
            '/n1/alerts/1/status': 'acknowledged',
        });
        expect(model.n1.alerts.map((alert) => alert.status)).toEqual(['acknowledged', 'acknowledged']);
    });

    it('ignores a patch pointer into a missing branch rather than throwing', () => {
        const model = {};
        expect(() => applyPatch(model, { '/missing/0/title': 'x' })).not.toThrow();
    });

    it('does not auto-create an out-of-range array index', () => {
        const model = { n1: { alerts: [{ status: 'open' }] } };
        applyPatch(model, { '/n1/alerts/7/status': 'acknowledged' });
        expect(model.n1.alerts).toHaveLength(1);
    });

    it('decodes escaped pointer tokens', () => {
        const model = { n1: { 'a/b': 1, 'c~d': 2 } };
        expect(getPointer(model, '/n1/a~1b')).toBe(1);
        expect(getPointer(model, '/n1/c~0d')).toBe(2);
    });

    it('treats a pointer without a leading slash as missing', () => {
        expect(getPointer({ a: 1 }, 'a')).toBeUndefined();
    });

    it('ignores a non-object patch', () => {
        const model = { n1: { value: 1 } };
        expect(() => applyPatch(model, null)).not.toThrow();
        expect(model.n1.value).toBe(1);
    });
});

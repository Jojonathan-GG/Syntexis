import { afterEach, describe, expect, it, vi } from 'vitest';
import { resolveTheme, storedTheme } from '../theme';

function stubBrowser({ stored = null, systemDark = false } = {}) {
    const store = new Map();

    if (stored !== null) {
        store.set('syntexis-theme', stored);
    }

    vi.stubGlobal('window', { matchMedia: () => ({ matches: systemDark }) });
    vi.stubGlobal('localStorage', {
        getItem: (key) => store.get(key) ?? null,
        setItem: (key, value) => store.set(key, value),
    });
}

afterEach(() => vi.unstubAllGlobals());

describe('resolveTheme', () => {
    it('follows the system preference for "system"', () => {
        stubBrowser({ systemDark: true });
        expect(resolveTheme('system')).toBe('dark');

        stubBrowser({ systemDark: false });
        expect(resolveTheme('system')).toBe('light');
    });

    it('returns explicit themes and falls back to light', () => {
        stubBrowser();

        expect(resolveTheme('dark')).toBe('dark');
        expect(resolveTheme('light')).toBe('light');
        expect(resolveTheme('sepia')).toBe('light');
    });
});

describe('storedTheme', () => {
    it('defaults to system and only accepts known themes', () => {
        stubBrowser();
        expect(storedTheme()).toBe('system');

        stubBrowser({ stored: 'dark' });
        expect(storedTheme()).toBe('dark');

        stubBrowser({ stored: 'sepia' });
        expect(storedTheme()).toBe('system');
    });
});

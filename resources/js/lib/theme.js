export const THEME_STORAGE_KEY = 'syntexis-theme';

export const THEMES = ['light', 'dark', 'system'];

/**
 * The theme saved on this device, defaulting to system.
 */
export function storedTheme() {
    try {
        const value = localStorage.getItem(THEME_STORAGE_KEY);

        return THEMES.includes(value) ? value : 'system';
    } catch {
        return 'system';
    }
}

export function systemPrefersDark() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

/**
 * Map a stored theme choice to the light/dark it renders as.
 */
export function resolveTheme(theme) {
    if (theme === 'system') {
        return systemPrefersDark() ? 'dark' : 'light';
    }

    return theme === 'dark' ? 'dark' : 'light';
}

/**
 * Apply a theme to the document and remember it on this device.
 */
export function applyTheme(theme, { persist = true } = {}) {
    const resolved = resolveTheme(theme);

    document.documentElement.classList.toggle('dark', resolved === 'dark');
    document.cookie = `${THEME_STORAGE_KEY}=${theme}; path=/; max-age=31536000; samesite=lax`;

    if (persist) {
        localStorage.setItem(THEME_STORAGE_KEY, theme);
    }

    return resolved;
}

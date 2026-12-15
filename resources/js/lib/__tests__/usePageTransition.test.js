import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/*
 * The router module is replaced wholesale: these tests are about the
 * skeleton/eligibility logic, not about Inertia's own event plumbing.
 */
const listeners = {};

vi.mock('@inertiajs/vue3', () => ({
    router: {
        on: vi.fn((event, callback) => {
            listeners[event] = callback;

            return () => delete listeners[event];
        }),
    },
}));

const { usePageTransition, resetPageTransitionForTesting, isFullNavigation, NAVIGATION_DELAY_MS } = await import('../usePageTransition');

const fullVisit = {
    method: 'get',
    url: '/pricing',
    prefetch: false,
    async: false,
    only: [],
    except: [],
};

const startVisit = (visit) => listeners.start?.({ detail: { visit } });
const finishVisit = (visit = fullVisit) => listeners.finish?.({ detail: { visit } });

describe('usePageTransition', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        resetPageTransitionForTesting();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('marks a full navigation and reveals the skeleton only after the delay', () => {
        const state = usePageTransition();

        startVisit(fullVisit);

        expect(state.navigating).toBe(true);
        expect(state.showSkeleton).toBe(false);

        vi.advanceTimersByTime(NAVIGATION_DELAY_MS - 1);
        expect(state.showSkeleton).toBe(false);

        vi.advanceTimersByTime(1);
        expect(state.showSkeleton).toBe(true);

        finishVisit();

        expect(state.navigating).toBe(false);
        expect(state.showSkeleton).toBe(false);
    });

    it('ignores prefetches, partial reloads, posts, and background visits', () => {
        usePageTransition();

        const ineligible = [
            { ...fullVisit, prefetch: true },
            { ...fullVisit, only: ['stats'] },
            { ...fullVisit, except: ['stats'] },
            { ...fullVisit, method: 'post' },
            { ...fullVisit, async: true },
        ];

        for (const visit of ineligible) {
            startVisit(visit);

            expect(usePageTransition().navigating).toBe(false);

            vi.advanceTimersByTime(NAVIGATION_DELAY_MS);

            expect(usePageTransition().showSkeleton).toBe(false);
        }
    });

    it('ignores a visit to the URL the user is already on (same-page reload)', () => {
        usePageTransition();

        startVisit({ ...fullVisit, url: window.location.href });

        expect(usePageTransition().navigating).toBe(false);

        vi.advanceTimersByTime(NAVIGATION_DELAY_MS);

        expect(usePageTransition().showSkeleton).toBe(false);
    });

    it('still classifies a visit that only differs by query string as a navigation', () => {
        expect(isFullNavigation({ ...fullVisit, url: `${window.location.href}?page=2` })).toBe(true);
    });

    it('clears the skeleton when the visit finishes on the new URL (regression)', () => {
        const state = usePageTransition();

        // Navigating / -> /pricing: at finish time Inertia has already pushed
        // the new URL, so the finish visit matches the current location. The
        // skeleton must still be cleared.
        startVisit(fullVisit);
        vi.advanceTimersByTime(NAVIGATION_DELAY_MS);
        expect(state.showSkeleton).toBe(true);

        finishVisit({ ...fullVisit, url: window.location.href });

        expect(state.navigating).toBe(false);
        expect(state.showSkeleton).toBe(false);
    });

    it('does not let a non-navigation finish cancel an in-flight navigation', () => {
        const state = usePageTransition();

        startVisit(fullVisit);
        finishVisit({ ...fullVisit, prefetch: true });

        expect(state.navigating).toBe(true);

        vi.advanceTimersByTime(NAVIGATION_DELAY_MS);

        expect(state.showSkeleton).toBe(true);
    });

    it('replaces a pending timer when a second navigation starts', () => {
        const state = usePageTransition();

        startVisit(fullVisit);
        startVisit({ ...fullVisit, url: '/dashboard' });
        finishVisit({ ...fullVisit, url: '/dashboard' });

        vi.advanceTimersByTime(NAVIGATION_DELAY_MS * 2);

        expect(state.showSkeleton).toBe(false);
        expect(state.navigating).toBe(false);
    });

    it('classifies visits consistently with the eligibility rule', () => {
        expect(isFullNavigation(fullVisit)).toBe(true);
        expect(isFullNavigation(null)).toBe(false);
        expect(isFullNavigation({ ...fullVisit, prefetch: true })).toBe(false);
        expect(isFullNavigation({ ...fullVisit, url: window.location.href })).toBe(false);
    });

    it('cancels a pending skeleton when the visit finishes before the delay', () => {
        usePageTransition();

        startVisit(fullVisit);
        finishVisit();

        vi.advanceTimersByTime(NAVIGATION_DELAY_MS * 2);

        expect(usePageTransition().showSkeleton).toBe(false);
    });
});

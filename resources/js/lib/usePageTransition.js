import { reactive, readonly } from 'vue';
import { router } from '@inertiajs/vue3';

/*
 * Page transition state.
 *
 * Cross-page movement is animated by the browser's View Transitions API, which
 * Inertia invokes on every swap (enabled globally through `defaults` in app.js).
 * This module adds the one thing that API cannot do on its own: a skeleton
 * page for navigations that take long enough that a bare cross-fade would
 * leave the user staring at a frozen old page.
 *
 * The skeleton only applies to real navigation — full-page GET visits to a
 * different URL. Form submissions, partial reloads, polls, prefetches, and
 * no-op reloads of the current page (the tour uses those to wait for a step's
 * DOM) all run visits too, but they own their in-place loading states and must
 * never blank the screen.
 */

const NAVIGATION_DELAY_MS = 250;

const state = reactive({
    navigating: false,
    showSkeleton: false,
});

let delayTimer = null;

/**
 * A visit whose finish/reset may touch the skeleton state: a plain GET that
 * is not a prefetch, a partial reload, or a background (async) request.
 *
 * Deliberately excludes the current-location check — by the time 'finish'
 * fires, Inertia has already pushed the new URL into the history bar, so the
 * visit ALWAYS matches the current location then. Filtering finishes the
 * same way starts are filtered would leave the skeleton on screen forever.
 */
function isRealVisit(visit) {
    return Boolean(
        visit &&
        !visit.prefetch &&
        !visit.async &&
        visit.method === 'get' &&
        (visit.only ?? []).length === 0 &&
        (visit.except ?? []).length === 0,
    );
}

/**
 * A skeleton is only meaningful for a visit that will swap the whole page:
 * a real visit (above) to a URL other than the one the user is on. A visit
 * to the current URL is a refresh — no page changes, so no skeleton and no
 * need to interrupt what is on screen (the tour reloads like this).
 */
function isFullNavigation(visit) {
    return isRealVisit(visit) && !isCurrentLocation(visit);
}

/**
 * A visit to the URL the user is already on is a refresh, not a navigation —
 * no page changes, so no skeleton (and no need to interrupt what is on screen).
 */
function isCurrentLocation(visit) {
    if (typeof window === 'undefined' || ! visit?.url) {
        return false;
    }

    try {
        const target = new URL(visit.url, window.location.origin);

        return (
            target.origin === window.location.origin &&
            target.pathname === window.location.pathname &&
            target.search === window.location.search
        );
    } catch {
        return false;
    }
}

function clearDelayTimer() {
    clearTimeout(delayTimer);
    delayTimer = null;
}

function handleStart(event) {
    if (! isFullNavigation(event.detail.visit)) {
        return;
    }

    // An overlapping second visit must not leave the first visit's timer
    // running past this visit's own finish.
    clearDelayTimer();

    state.navigating = true;
    // Most visits resolve in well under a second; showing a skeleton for
    // every one of them would feel slower than a brief moment of stillness.
    // The skeleton only appears once the visit is actually dragging on.
    delayTimer = setTimeout(() => {
        state.showSkeleton = true;
    }, NAVIGATION_DELAY_MS);
}

function handleFinish(event) {
    // Inertia fires finish for every request, including prefetches and
    // partial reloads that start never announced. Only a real visit's
    // finish may cancel its own skeleton — see isRealVisit for why the
    // current-location check must not apply here.
    if (! isRealVisit(event.detail.visit)) {
        return;
    }

    clearDelayTimer();
    state.navigating = false;
    state.showSkeleton = false;
}

let unsubscribe = null;

function ensureListeners() {
    if (unsubscribe || typeof window === 'undefined') {
        return;
    }

    const offStart = router.on('start', handleStart);
    const offFinish = router.on('finish', handleFinish);

    unsubscribe = () => {
        offStart();
        offFinish();
    };
}

export function usePageTransition() {
    ensureListeners();

    return readonly(state);
}

export function resetPageTransitionForTesting() {
    clearDelayTimer();
    state.navigating = false;
    state.showSkeleton = false;
}

export { NAVIGATION_DELAY_MS, isFullNavigation };

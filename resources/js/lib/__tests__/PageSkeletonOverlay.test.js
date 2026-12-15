import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

/*
 * The router module is replaced wholesale so the component can be driven
 * through the same router events it listens to in production.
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

const { default: PageSkeletonOverlay } = await import('../../Components/PageSkeletonOverlay.vue');
const { NAVIGATION_DELAY_MS } = await import('../usePageTransition');

const fullVisit = {
    method: 'get',
    url: '/pricing',
    prefetch: false,
    async: false,
    only: [],
    except: [],
};

const startVisit = (visit) => listeners.start?.({ detail: { visit } });
const finishVisit = () => listeners.finish?.({ detail: { visit: fullVisit } });

describe('PageSkeletonOverlay', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    /*
     * Guards against the classic reactive-destructure bug: the template must
     * read the transition state proxy, not a destructured snapshot, or the
     * overlay never appears no matter what the router events say.
     */
    it('renders the skeleton once a navigation outlasts the delay', async () => {
        const wrapper = mount(PageSkeletonOverlay);

        expect(wrapper.find('.skeleton-overlay').exists()).toBe(false);

        startVisit(fullVisit);

        await vi.advanceTimersByTimeAsync(NAVIGATION_DELAY_MS - 1);
        await flushPromises();
        expect(wrapper.find('.skeleton-overlay').exists()).toBe(false);

        await vi.advanceTimersByTimeAsync(1);
        await flushPromises();
        expect(wrapper.find('.skeleton-overlay').exists()).toBe(true);
        expect(wrapper.find('[role="status"][aria-label="Loading page"]').exists()).toBe(true);

        finishVisit();

        await flushPromises();
        expect(wrapper.find('.skeleton-overlay').exists()).toBe(false);

        wrapper.unmount();
    });

    it('stays hidden for visits that are not full navigations', async () => {
        const wrapper = mount(PageSkeletonOverlay);

        startVisit({ ...fullVisit, prefetch: true });
        startVisit({ ...fullVisit, method: 'post' });
        startVisit({ ...fullVisit, url: window.location.href });

        await vi.advanceTimersByTimeAsync(NAVIGATION_DELAY_MS * 2);
        await flushPromises();

        expect(wrapper.find('.skeleton-overlay').exists()).toBe(false);

        wrapper.unmount();
    });
});

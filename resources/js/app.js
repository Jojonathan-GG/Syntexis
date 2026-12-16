import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h, ref, watchEffect } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import PageSkeletonOverlay from './Components/PageSkeletonOverlay.vue';
import TourOverlay from './Components/Tour/TourOverlay.vue';
import { usePageTransition } from './lib/usePageTransition';

const appName = import.meta.env.VITE_APP_NAME || 'Syntexis';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    defaults: {
        // Animate every page swap with the browser's View Transitions API —
        // a GPU-composited cross-fade that degrades to an instant swap where
        // unsupported. Explicit per-visit viewTransition values (including
        // opt-outs like prefetches, which pass false) are respected — Inertia
        // merges these defaults over the caller's options, so any explicit
        // value must be left alone.
        visitOptions: (href, options) =>
            options.viewTransition !== undefined ? {} : { viewTransition: true },
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        const Root = {
            /*
             * A plain host div keeps a stable handle on the page subtree so it
             * can be made inert while the skeleton overlay covers it — a
             * keyboard user must not be able to Tab into a page they cannot
             * see. The overlays are siblings, outside the host, so they stay
             * interactive.
             */
            setup() {
                const appHost = ref(null);
                const transition = usePageTransition();

                watchEffect(() => {
                    if (appHost.value) {
                        appHost.value.inert = transition.showSkeleton;
                        appHost.value.setAttribute('aria-busy', String(transition.navigating));
                    }
                });

                return () =>
                    h('div', { ref: appHost }, [
                        h(App, props),
                    ]);
            },
        };

        return createApp({
            render: () => [h(Root), h(PageSkeletonOverlay), h(TourOverlay)],
        })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#D6462F',
    },
});

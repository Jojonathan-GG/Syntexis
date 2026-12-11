import { beforeAll, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import LandingLayout from '../LandingLayout.vue';

const routeTable = {
    'landing.index': '/',
    'features.index': '/features',
    'integrations.index': '/integrations',
    'security.index': '/security',
    'pricing.index': '/pricing',
    'about.index': '/about',
    'changelog.index': '/changelog',
    'contact.show': '/contact',
    'legal.terms': '/terms',
    'legal.privacy': '/privacy',
    login: '/login',
    register: '/register',
};

const LinkStub = {
    props: ['href'],
    template: '<a :href="href"><slot /></a>',
};

// Ziggy defines a real global `route()` through @routes in app.blade.php, and
// `<script setup>` reads it from module scope — so the test stubs the global as
// well as the render-context mock.
beforeAll(() => {
    vi.stubGlobal('route', (name) => routeTable[name] ?? `/${name}`);
});

function mountLayout() {
    return mount(LandingLayout, {
        slots: { default: '<p>page</p>' },
        global: {
            mocks: { route: (name) => routeTable[name] ?? `/${name}` },
            stubs: { Link: LinkStub, BrandLogo: true },
        },
    });
}

describe('marketing layout navigation', () => {
    it('links to every new page from the header or footer', () => {
        const hrefs = mountLayout()
            .findAll('a')
            .map((link) => link.attributes('href'));

        for (const path of ['/features', '/integrations', '/security', '/about', '/changelog', '/pricing']) {
            expect(hrefs).toContain(path);
        }
    });

    it('sends in-page anchors to the landing page rather than a bare hash', () => {
        const hrefs = mountLayout()
            .findAll('a')
            .map((link) => link.attributes('href'));

        expect(hrefs).toContain('/#how');
        expect(hrefs).toContain('/#stack');
        expect(hrefs).not.toContain('#how');
        expect(hrefs).not.toContain('#stack');
    });

    it('keeps the mobile menu closed until the toggle is pressed, and closes it again', async () => {
        const wrapper = mountLayout();
        const toggle = wrapper.get('[data-nav-toggle]');

        expect(wrapper.find('[data-nav-panel]').exists()).toBe(false);

        await toggle.trigger('click');
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(true);

        await toggle.trigger('click');
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(false);
    });

    it('closes the mobile menu on Escape', async () => {
        const wrapper = mountLayout();

        await wrapper.get('[data-nav-toggle]').trigger('click');
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(true);

        // The listener sits on window so Escape works wherever focus is in the header.
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await wrapper.vm.$nextTick();
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(false);
    });
});

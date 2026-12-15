import { beforeAll, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const routeTable = {
    login: '/login',
    register: '/register',
    'password.request': '/forgot-password',
};

/*
 * Head and Link reach into Inertia's page context, which a bare mount does
 * not provide; replace them at the module level while keeping the real
 * useForm so the forms are exercised as written.
 */
vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const actual = await importOriginal();

    return {
        ...actual,
        Head: { name: 'Head', template: '<div />' },
        Link: { props: ['href', 'method'], template: '<a :href="href"><slot /></a>' },
    };
});

// Ziggy defines a real global `route()` through @routes in app.blade.php, and
// `<script setup>` reads it from module scope — so the test stubs the global as
// well as the render-context mock.
beforeAll(() => {
    vi.stubGlobal('route', (name) => routeTable[name] ?? `/${name}`);
});

const { default: AuthPanel } = await import('../AuthPanel.vue');

const mountPanel = (props = {}) =>
    mount(AuthPanel, {
        props,
        global: {
            mocks: { route: (name) => routeTable[name] ?? `/${name}` },
            stubs: { BrandLogo: true },
        },
    });

describe('AuthPanel', () => {
    it('renders the login form first and only login fields', () => {
        const wrapper = mountPanel({ initialMode: 'login' });

        expect(wrapper.find('input#email').exists()).toBe(true);
        expect(wrapper.find('input#password').exists()).toBe(true);
        expect(wrapper.find('input#name').exists()).toBe(false);
        expect(wrapper.text()).toContain('Sign in to Syntexis');

        wrapper.unmount();
    });

    it('switches to the register form without a reload and updates the URL', async () => {
        const replaceState = vi.spyOn(window.history, 'replaceState');

        const wrapper = mountPanel({ initialMode: 'login' });

        await wrapper.findAll('button[role="tab"]')[1].trigger('click');

        expect(wrapper.find('input#name').exists()).toBe(true);
        expect(wrapper.find('input#register-password_confirmation').exists()).toBe(true);
        expect(wrapper.text()).toContain('Create your workspace');

        // Arg 0 is whatever history state was current (null in jsdom).
        const call = replaceState.mock.calls.at(-1);
        expect(call[1]).toBe('');
        expect(call[2]).toBe('/register');

        wrapper.unmount();

        replaceState.mockRestore();
    });

    it('renders the register mode reactively in the brand panel', async () => {
        const wrapper = mountPanel({ initialMode: 'login' });

        expect(wrapper.text()).toContain('Welcome back');

        await wrapper.findAll('button[role="tab"]')[1].trigger('click');

        expect(wrapper.text()).toContain('Fuse every system');

        wrapper.unmount();
    });

    it('starts in register mode when entered from the register route', () => {
        const wrapper = mountPanel({ initialMode: 'register' });

        expect(wrapper.find('input#name').exists()).toBe(true);
        expect(wrapper.find('input#register-email').exists()).toBe(true);

        wrapper.unmount();
    });
});

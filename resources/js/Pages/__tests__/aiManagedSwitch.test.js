import { describe, expect, it, beforeEach, vi } from 'vitest';
import { mount, config } from '@vue/test-utils';

// Inertia's Head component needs a $headManager global.
config.global.mocks = { $headManager: { createProvider: () => ({ disconnect: () => {}, preferredAttribute: () => 'data-inertia', update: () => {} }) } };

// Build a mutable module-level page holder, then swap it into the
// @inertiajs/vue3 mock so usePage()/route() resolve without booting the app.
const pageState = {
    value: {
        props: { auth: { user: { id: 1, name: "Admin", role: "admin", email: "a@b.c" } } },
        url: '/profile',
        component: 'Profile/Edit',
        version: null,
        clearHistory: false,
        deferredProps: {},
    },
};

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const actual = await importOriginal();
    return {
        ...actual,
        usePage: () => pageState.value,
        route: (name) => `/${String(name).replace(/\./g, '/')}`,
        useForm: (form) => ({
            ...form,
            processing: false,
            errors: {},
            reset: vi.fn(),
            put: vi.fn(),
            recentlySuccessful: false,
        }),
    };
});

import Edit from '../Profile/Edit.vue';

const adminPageProps = (aiSettings) => ({
    auth: { user: { id: 1, name: 'Admin', role: 'admin', email: 'a@b.c' } },
    aiSettings,
    sessions: [],
});

const stubs = {
    AppShell: { template: '<div><slot /></div>' },
    Head: true,
    PageHeader: { template: '<div><slot /></div>' },
    Tabs: { template: '<div><slot /></div>' },
    TabsContent: { template: '<div><slot /></div>' },
    TabsList: true,
    TabsTrigger: true,
    DeleteUserForm: true,
    UpdatePasswordForm: true,
    UpdateProfileInformationForm: true,
    AvatarForm: true,
    AppearanceForm: true,
    NotificationsForm: true,
    SessionsSection: true,
    AdminTab: true,
    BillingTab: true,
    Separator: true,
};

const mountEdit = (aiSettings) => mount(Edit, {
    props: adminPageProps(aiSettings),
    global: { stubs },
});

describe('admin AI card managed switch', () => {
    it('shows managed AI as ON when the workspace has not opted out', () => {
        const wrapper = mountEdit({
            provider: 'openai',
            base_url: 'https://api.test/v1',
            model: 'm',
            is_enabled: true,
            has_api_key: true,
            configured: true,
            managed_available: true,
            managed_disabled: false,
        });

        expect(wrapper.find('#ai-managed').exists()).toBe(true);
        expect(wrapper.find('#ai-managed').attributes('data-state')).toBe('checked');
    });

    it('shows managed AI as OFF when the workspace opted out', () => {
        const wrapper = mountEdit({
            provider: 'openai',
            base_url: 'https://api.test/v1',
            model: 'm',
            is_enabled: true,
            has_api_key: true,
            configured: true,
            managed_available: true,
            managed_disabled: true,
        });

        expect(wrapper.find('#ai-managed').attributes('data-state')).toBe('unchecked');
    });
});

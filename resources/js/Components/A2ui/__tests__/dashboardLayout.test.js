import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import DashboardLayout from '../DashboardLayout.vue';

const surface = {
    id: 'dashboard:1',
    tree: {
        id: 'root',
        component: 'container',
        props: {},
        binding: null,
        meta: { title: 'Root', hidden: false, origin: 'system', section: 'overview' },
        children: [
            {
                id: 'n1',
                component: 'text',
                props: { value: 'From the surface' },
                binding: null,
                meta: { title: 'Note', hidden: false, origin: 'generated', section: 'overview' },
                children: [],
            },
        ],
    },
    data: {},
    bindings: {},
    catalog_version: 1,
};

describe('DashboardLayout', () => {
    it('renders the surface when one is present', () => {
        const wrapper = mount(DashboardLayout, {
            props: { surface },
            slots: { default: '<p>Legacy grid</p>' },
        });

        expect(wrapper.text()).toContain('From the surface');
        expect(wrapper.text()).not.toContain('Legacy grid');
    });

    it('renders the legacy fallback when there is no surface', () => {
        const wrapper = mount(DashboardLayout, {
            props: { surface: null },
            slots: { default: '<p>Legacy grid</p>' },
        });

        expect(wrapper.text()).toContain('Legacy grid');
    });
});

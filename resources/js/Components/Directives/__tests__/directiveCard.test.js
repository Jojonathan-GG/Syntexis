import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import DirectiveCard from '../DirectiveCard.vue';

const sample = {
    id: 1,
    dataset_id: 3,
    dataset_name: 'Orders',
    action: 'pricing',
    priority: 'high',
    title: 'Review pricing in EMEA',
    summary: 'EMEA nets 2.5% against 15.8% across the dataset.',
    segment: { field: 'region', value: 'EMEA' },
    evidence: { margin: 0.025, rows: 4 },
    sample_size: 4,
    computed_at: '2026-12-11T03:00:00+00:00',
    surface: {
        id: 'dir_root',
        component: 'section',
        props: { title: 'EMEA' },
        binding: null,
        children: [],
        meta: { title: 'EMEA', hidden: false, origin: 'system', section: 'directives' },
    },
    surface_data: {},
    status: 'new',
};

const stubs = { SurfaceView: { template: '<div class="surface-stub" />' } };

describe('DirectiveCard', () => {
    it('renders the title, action badge and sample size', () => {
        const wrapper = mount(DirectiveCard, { props: { directive: sample }, global: { stubs } });

        expect(wrapper.text()).toContain('Review pricing in EMEA');
        expect(wrapper.text()).toContain('Pricing');
        expect(wrapper.text()).toContain('4 records');
    });

    it('hides the evidence surface until it is toggled', async () => {
        const wrapper = mount(DirectiveCard, { props: { directive: sample }, global: { stubs } });

        expect(wrapper.find('.surface-stub').exists()).toBe(false);

        await wrapper.find('[data-test="evidence-toggle"]').trigger('click');

        expect(wrapper.find('.surface-stub').exists()).toBe(true);
    });

    it('emits a status change when dismissed', async () => {
        const wrapper = mount(DirectiveCard, { props: { directive: sample }, global: { stubs } });

        await wrapper.find('[data-test="dismiss"]').trigger('click');

        expect(wrapper.emitted('status')[0]).toEqual(['dismissed']);
    });

    it('renders resolved directives without status controls', () => {
        const wrapper = mount(DirectiveCard, {
            props: { directive: { ...sample, status: 'done' }, readonly: true },
            global: { stubs },
        });

        expect(wrapper.find('[data-test="dismiss"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('as of');
    });
});

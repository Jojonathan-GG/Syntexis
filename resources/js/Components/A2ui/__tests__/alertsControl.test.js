import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import List from '../catalog/List.vue';

const alertsNode = {
    id: 'n_alerts',
    component: 'list',
    props: { title: 'Alerts', source: 'alerts_feed' },
    binding: { name: 'alerts_feed', dataset_id: null, params: {} },
    children: [],
    meta: { title: 'Alerts', hidden: false, origin: 'generated', section: 'overview' },
};

describe('alerts list', () => {
    it('renders an acknowledge control per open alert without needing a child node', async () => {
        const wrapper = mount(List, {
            props: {
                node: alertsNode,
                data: { alerts: [{ id: 7, title: 'Spike', severity: 'warning', source: 'metric', status: 'open', created_at: null }] },
            },
        });

        const controls = wrapper.findAll('[data-control]');
        expect(controls).toHaveLength(1);

        await controls[0].trigger('click');
        const emitted = wrapper.emitted('invoke');
        expect(emitted).toBeTruthy();
        expect(emitted[0][0]).toMatchObject({ function: 'acknowledge_alert', target: '7' });
    });

    it('hides the control once the alert is acknowledged', () => {
        const wrapper = mount(List, {
            props: {
                node: alertsNode,
                data: { alerts: [{ id: 7, title: 'Spike', severity: 'warning', source: 'metric', status: 'acknowledged', created_at: null }] },
            },
        });

        expect(wrapper.findAll('[data-control]')).toHaveLength(0);
    });
});

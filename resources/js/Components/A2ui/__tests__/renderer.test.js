import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import SurfaceView from '../SurfaceView.vue';

const tree = {
    id: 'root',
    component: 'container',
    props: {},
    binding: null,
    meta: { title: 'Root', hidden: false, origin: 'system', section: 'overview' },
    children: [
        {
            id: 'n1',
            component: 'text',
            props: { value: 'Hello' },
            binding: null,
            meta: { title: 'Greeting', hidden: false, origin: 'user', section: 'overview' },
            children: [],
        },
        {
            id: 'n2',
            component: 'unknown_thing',
            props: {},
            binding: null,
            meta: { title: 'Mystery', hidden: false, origin: 'ai_accepted', section: 'overview' },
            children: [],
        },
    ],
};

describe('SurfaceView', () => {
    it('renders known nodes and silently skips unknown ones', () => {
        const wrapper = mount(SurfaceView, { props: { tree, data: {}, bindings: {} } });

        expect(wrapper.text()).toContain('Hello');
        expect(wrapper.findAll('[data-node-id]')).toHaveLength(1);
    });

    it('renders text props as inert text, never as markup', () => {
        const injected = {
            ...tree,
            children: [
                {
                    ...tree.children[0],
                    props: { value: '<img src=x onerror="alert(1)">' },
                },
            ],
        };

        const wrapper = mount(SurfaceView, { props: { tree: injected, data: {}, bindings: {} } });

        expect(wrapper.find('img').exists()).toBe(false);
        expect(wrapper.text()).toContain('onerror');
    });

    it('renders an unavailable node with its reason', () => {
        const unavailable = {
            id: 'u1',
            component: 'unavailable',
            props: { reason: 'dataset_missing' },
            binding: null,
            meta: { title: 'Unavailable', hidden: false, origin: 'system', section: 'overview' },
            children: [],
        };

        const wrapper = mount(SurfaceView, {
            props: { tree: { ...tree, children: [unavailable] }, data: {}, bindings: {} },
        });

        expect(wrapper.text()).toContain('dataset_missing');
    });

    it('renders a metric from the data model by node id', () => {
        const metric = {
            id: 'm1',
            component: 'metric',
            props: { label: 'Revenue' },
            binding: { name: 'stat_aggregate', dataset_id: 1, params: {} },
            meta: { title: 'Revenue', hidden: false, origin: 'generated', section: 'overview' },
            children: [],
        };

        const wrapper = mount(SurfaceView, {
            props: {
                tree: { ...tree, children: [metric] },
                data: { m1: { value: 1234, series: [1, 2] } },
                bindings: { m1: 'stat_aggregate:1:abc' },
            },
        });

        expect(wrapper.text()).toContain('Revenue');
        expect(wrapper.text()).toContain('1,234');
    });

    it('omits hidden nodes from the rendered tree', () => {
        const hidden = { ...tree.children[0], meta: { ...tree.children[0].meta, hidden: true } };

        const wrapper = mount(SurfaceView, {
            props: { tree: { ...tree, children: [hidden] }, data: {}, bindings: {} },
        });

        expect(wrapper.findAll('[data-node-id]')).toHaveLength(0);
    });
});

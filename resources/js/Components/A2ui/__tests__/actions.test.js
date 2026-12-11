import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import Renderer from '../Renderer.vue';

const control = (id, fn) => ({
    id,
    component: 'control',
    props: { label: 'Ack', function: fn, target: '7' },
    binding: null,
    children: [],
    meta: { title: 'Ack', hidden: false, origin: 'generated', section: 'overview' },
});

const tree = (...children) => ({
    id: 'root',
    component: 'container',
    props: {},
    binding: null,
    children,
    meta: { title: 'Root', hidden: false, origin: 'system', section: 'overview' },
});

const surfaceWith = (node, data) => ({
    id: 's1',
    tree: tree(node),
    data,
    bindings: {},
    catalog_version: 1,
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('renderer actions', () => {
    it('applies the returned patch to the data model', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                ok: true,
                patch: { '/n1/alerts/0/status': 'acknowledged' },
                invalidated_queries: ['alerts_feed:0:abc'],
            }),
        });
        vi.stubGlobal('fetch', fetchMock);

        const wrapper = mount(Renderer, {
            props: {
                surface: surfaceWith(control('n1', 'acknowledge_alert'), {
                    n1: { alerts: [{ status: 'open' }] },
                }),
            },
        });

        await wrapper.find('[data-control]').trigger('click');
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(wrapper.vm.model.n1.alerts[0].status).toBe('acknowledged');
    });

    it('does not fire an action on mount', async () => {
        const fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);

        mount(Renderer, {
            props: { surface: surfaceWith(control('n1', 'acknowledge_alert'), { n1: { alerts: [] } }) },
        });

        await flushPromises();

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('leaves the model untouched when the action fails', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: false,
            status: 403,
            json: async () => ({ message: 'Forbidden' }),
        });
        vi.stubGlobal('fetch', fetchMock);

        const wrapper = mount(Renderer, {
            props: {
                surface: surfaceWith(control('n1', 'acknowledge_alert'), {
                    n1: { alerts: [{ status: 'open' }] },
                }),
            },
        });

        await wrapper.find('[data-control]').trigger('click');
        await flushPromises();

        expect(wrapper.vm.model.n1.alerts[0].status).toBe('open');
    });
});

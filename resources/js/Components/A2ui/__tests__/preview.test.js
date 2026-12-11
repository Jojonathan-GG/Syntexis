import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import ProposalPreview from '../ProposalPreview.vue';

describe('ProposalPreview', () => {
    it('renders an insert proposal node through the surface renderer', () => {
        const wrapper = mount(ProposalPreview, {
            props: {
                proposal: {
                    kind: 'insert',
                    payload: {
                        op: 'insert',
                        node: {
                            id: 'n9',
                            component: 'text',
                            props: { value: 'Preview' },
                            binding: null,
                            children: [],
                            meta: { title: 'Preview', hidden: false, origin: 'ai_accepted', section: 'overview' },
                        },
                    },
                },
                data: {},
                bindings: {},
            },
        });

        expect(wrapper.text()).toContain('Preview');
    });

    it('renders no preview for a proposal that carries no node', () => {
        const wrapper = mount(ProposalPreview, {
            props: {
                proposal: { kind: 'retitle', payload: { op: 'retitle', node_id: 'n1', title: 'X' } },
                data: {},
                bindings: {},
            },
        });

        expect(wrapper.find('[data-node-id]').exists()).toBe(false);
    });
});

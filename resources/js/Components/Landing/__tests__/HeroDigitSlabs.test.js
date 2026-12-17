import { describe, expect, it, beforeEach, afterEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';

/**
 * Three is lazy-imported by the component and can never really run in jsdom
 * (no WebGL), so every class the component touches becomes a stub we can
 * assert against.
 */
const rendererStub = {
    domElement: document.createElement('canvas'),
    setPixelRatio: vi.fn(),
    setSize: vi.fn(),
    render: vi.fn(),
    dispose: vi.fn(),
};

vi.mock('three', () => ({
    Scene: class {
        constructor() {
            this.children = [];
        }

        add(...objects) {
            this.children.push(...objects);
        }
    },
    PerspectiveCamera: class {
        constructor() {
            this.position = { set: vi.fn() };
            this.aspect = 1;
        }

        lookAt() {}

        updateProjectionMatrix() {}
    },
    WebGLRenderer: class {
        constructor() {
            return rendererStub;
        }
    },
    InstancedMesh: class {
        constructor(geometry, material, capacity) {
            this.geometry = geometry;
            this.material = material;
            this.capacity = capacity;
            this.count = 0;
            this.frustumCulled = true;
            this.instanceMatrix = { array: new Float32Array(16 * capacity), needsUpdate: false };
            this.instanceColor = null;
        }

        setMatrixAt(slot, matrix) {
            this.instanceMatrix.array.set(matrix.array, slot * 16);
        }

        setColorAt(slot, color) {
            if (!this.instanceColor) {
                this.instanceColor = { array: new Float32Array(3 * this.capacity), needsUpdate: false };
            }

            this.instanceColor.array[slot * 3] = color.r;
            this.instanceColor.array[slot * 3 + 1] = color.g;
            this.instanceColor.array[slot * 3 + 2] = color.b;
        }
    },
    PlaneGeometry: class {
        constructor() {
            this.attributes = { uv: { count: 4, getX: () => 0, setX: vi.fn() } };
        }

        rotateX() {}

        dispose() {}
    },
    MeshBasicMaterial: class {
        dispose() {}
    },
    CanvasTexture: class {
        dispose() {}
    },
    Fog: class {},
    Group: class {
        constructor() {
            this.children = [];
            this.position = { set: vi.fn(), y: 0 };
        }

        add(...objects) {
            this.children.push(...objects);
        }
    },
    Matrix4: class {
        constructor() {
            this.array = new Float32Array(16);
        }

        makeTranslation() {
            return this;
        }
    },
    Color: class {
        constructor() {
            this.r = 1;
            this.g = 1;
            this.b = 1;
        }

        set() {
            return this;
        }

        multiplyScalar() {
            return this;
        }
    },
    Vector3: class {},
}));

import HeroDigitSlabs from '../HeroDigitSlabs.vue';

// jsdom has no ResizeObserver; the component observes its host.
class ResizeObserverStub {
    observe() {}

    unobserve() {}

    disconnect() {}
}

window.ResizeObserver = window.ResizeObserver || ResizeObserverStub;

// jsdom's canvas has no 2d context; the glyph atlas needs one.
const context2dStub = {
    font: '',
    textAlign: '',
    textBaseline: '',
    fillStyle: '',
    fillText: vi.fn(),
    clearRect: vi.fn(),
};

HTMLCanvasElement.prototype.getContext = vi.fn(() => context2dStub);

const realMatchMedia = window.matchMedia;
const realRaf = window.requestAnimationFrame;
const realCaf = window.cancelAnimationFrame;

describe('HeroDigitSlabs', () => {
    beforeEach(() => {
        vi.clearAllMocks();

        window.matchMedia = vi.fn().mockReturnValue({ matches: false });
        window.requestAnimationFrame = vi.fn().mockReturnValue(1);
        window.cancelAnimationFrame = vi.fn();
    });

    afterEach(() => {
        window.matchMedia = realMatchMedia;
        window.requestAnimationFrame = realRaf;
        window.cancelAnimationFrame = realCaf;
    });

    it('mounts and lazy-imports three', async () => {
        const wrapper = mount(HeroDigitSlabs);
        await flushPromises();

        expect(wrapper.find('div[aria-hidden="true"]').exists()).toBe(true);
        expect(wrapper.element.querySelector('canvas')).not.toBeNull();

        wrapper.unmount();
    });

    it('schedules an animation loop when motion is allowed', async () => {
        const wrapper = mount(HeroDigitSlabs);
        await flushPromises();

        expect(window.requestAnimationFrame).toHaveBeenCalled();

        wrapper.unmount();
    });

    it('renders a static stack under reduced motion', async () => {
        window.matchMedia = vi.fn().mockReturnValue({ matches: true });

        const wrapper = mount(HeroDigitSlabs);
        await flushPromises();

        expect(window.requestAnimationFrame).not.toHaveBeenCalled();
        expect(rendererStub.render).toHaveBeenCalled();

        wrapper.unmount();
    });

    it('disposes on unmount', async () => {
        const wrapper = mount(HeroDigitSlabs);
        await flushPromises();

        wrapper.unmount();

        expect(rendererStub.dispose).toHaveBeenCalled();
        expect(window.cancelAnimationFrame).toHaveBeenCalled();
    });
});

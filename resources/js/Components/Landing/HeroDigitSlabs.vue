<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { buildLayerInstances, LAYER_COUNT, LAYER_SPACING } from './layerLayout.js';

/**
 * Perpetual strata of digits for the landing hero: layers of digit quads
 * stack upward, settle, and the bottom layer sinks below a floor and fades.
 *
 * It is the hero's background, not a decoration inside it: the product's
 * claim is that it finds structure in a mess, so the sediment is what you
 * land on. Three is lazy-imported so only the landing page pays for it.
 */
const host = ref(null);
const stage = ref(null);

const SPAWN_INTERVAL_MS = 1600;
const DROP_DURATION_MS = 900;
/** Slots below the floor a layer traverses while fading out. */
const FLOOR_SINK_SLOTS = 1.6;
const DROP_HEIGHT_SLOTS = 1.2;
/** Digit grid bounds across the field; columns derive from the host width. */
const COLUMNS_MIN = 20;
const COLUMNS_MAX = 48;
const GRID_ROWS = 12;
/** World size of one digit quad. */
const COL_W = 0.28;
const ROW_D = 0.3;
/** Fraction of the visible width the digit field spans. */
const FIELD_FRACTION = 0.62;
/** Quiet ground fraction on the left, under the headline. */
const SPARSE_FROM = 0.55;
/** Capacity of each per-glyph instanced mesh, with overflow headroom. */
const MESH_CAPACITY = 128;
/** Base opacity of digit quads over the transparent canvas. */
const BASE_OPACITY = 0.9;
/** Camera framing: low and oblique, top slot and drop zone in frame. */
const FOV = 40;
const CAMERA_Y = 4.6;
const LOOK_AT_Y = 2;
const STACK_DISTANCE = 10;

let three = null;
let renderer = null;
let scene = null;
let camera = null;
let observer = null;
let frame = 0;
let rafActive = false;
let stopped = false;
let disposed = false;
let lastTickAt = 0;
let layers = [];
let nextLayerIndex = 0;
let stackOffset = 0;
let atlasTexture = null;
let tileGeometry = [];
let sharedMaterial = null;
let columns = COLUMNS_MIN;
let tokens = { ink: '#fafaf8', ground: '#14161a' };
let groundColor = null;
/**
 * Read the Ledger tokens off the stage so light and dark agree.
 *
 * @param {HTMLElement} element
 * @returns {{ ink: string, ground: string }}
 */
const readTokens = (element) => {
    const styles = getComputedStyle(element);

    // On the inverted hero, the "ink" is the page background colour.
    return {
        ink: styles.getPropertyValue('--background').trim() || '#fafaf8',
        ground: styles.getPropertyValue('--foreground').trim() || '#14161a',
    };
};

/**
 * Bake the digit atlas: ten tiles of one texture, glyphs drawn white so the
 * per-instance colour carries the ink once (not squared).
 *
 * @returns {HTMLCanvasElement | null}
 */
const buildAtlasCanvas = () => {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return null;
    }

    const tile = 64;

    canvas.width = tile * 10;
    canvas.height = tile;
    ctx.font = `500 40px 'JetBrains Mono', ui-monospace, monospace`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#ffffff';

    for (let glyph = 0; glyph < 10; glyph += 1) {
        ctx.fillText(String(glyph), glyph * tile + tile / 2, tile / 2 + 2);
    }

    return canvas;
};

/**
 * One plane geometry per glyph, UVs remapped to that glyph's atlas tile and
 * rotated flat so digits lie on the layer like print.
 *
 * @returns {void}
 */
const buildGeometries = () => {
    const tileWidth = 1 / 10;

    tileGeometry = [];

    for (let glyph = 0; glyph < 10; glyph += 1) {
        const geometry = new three.PlaneGeometry(COL_W, ROW_D);

        geometry.rotateX(-Math.PI / 2);

        const uv = geometry.attributes.uv;

        for (let index = 0; index < uv.count; index += 1) {
            uv.setX(index, (uv.getX(index) + glyph) * tileWidth);
        }

        tileGeometry.push(geometry);
    }
};

/**
 * Digit columns for the current host width: the field spans a fixed fraction
 * of the world width visible at the stack's distance.
 *
 * @returns {number}
 */
const deriveColumns = () => {
    if (!host.value) {
        return COLUMNS_MIN;
    }

    const aspect = host.value.clientWidth / Math.max(1, host.value.clientHeight);
    const visibleHeight = 2 * Math.tan((FOV / 2) * (Math.PI / 180)) * STACK_DISTANCE;
    const fieldWorldWidth = visibleHeight * aspect * FIELD_FRACTION;

    return Math.min(COLUMNS_MAX, Math.max(COLUMNS_MIN, Math.round(fieldWorldWidth / COL_W)));
};

/**
 * Rest height of a stack slot. The whole conveyor drifts down at one slot
 * per spawn interval, so the stack never grows.
 *
 * @param {number} index
 * @returns {number}
 */
const restY = (index) => (index - stackOffset) * LAYER_SPACING;

const easeOutCubic = (t) => 1 - (1 - t) ** 3;

/**
 * (Re)fill a layer with fresh digits at a given slot, storing each
 * instance's settled colour so the fade can lerp toward the ground.
 *
 * @param {{ meshes: object[], baseColors: Float32Array, baseTint: number, index: number, dropStart: number, fading: boolean }} layer
 * @param {number} index
 * @returns {void}
 */
const refillLayer = (layer, index) => {
    layer.index = index;
    layer.dropStart = performance.now();
    layer.baseTint = 0.8 + Math.random() * 0.2;

    const instances = buildLayerInstances({
        columns,
        rows: GRID_ROWS,
        sparseFrom: SPARSE_FROM,
    });
    const counts = new Array(10).fill(0);
    const baseColors = new Float32Array(10 * MESH_CAPACITY * 3);

    for (const instance of instances) {
        counts[instance.glyphIndex] += 1;
    }

    const ink = new three.Color(tokens.ink);

    for (let glyph = 0; glyph < 10; glyph += 1) {
        const mesh = layer.meshes[glyph];

        mesh.count = Math.min(MESH_CAPACITY, counts[glyph]);
        mesh.instanceMatrix.needsUpdate = true;
    }

    const fill = new Array(10).fill(0);
    const matrix = new three.Matrix4();
    const tinted = new three.Color();

    for (const instance of instances) {
        const glyph = instance.glyphIndex;
        const mesh = layer.meshes[glyph];
        const slot = fill[glyph];

        if (slot >= MESH_CAPACITY) {
            continue;
        }

        const x = (instance.col - columns / 2) * COL_W;
        const z = (instance.row - GRID_ROWS / 2) * ROW_D;
        const tint = instance.tint * layer.baseTint;

        matrix.makeTranslation(x, 0, z);
        mesh.setMatrixAt(slot, matrix);

        tinted.copy(ink).multiplyScalar(tint);
        mesh.setColorAt(slot, tinted);

        const colorSlot = (glyph * MESH_CAPACITY + slot) * 3;

        baseColors[colorSlot] = tinted.r;
        baseColors[colorSlot + 1] = tinted.g;
        baseColors[colorSlot + 2] = tinted.b;
        fill[glyph] += 1;
    }

    layer.baseColors = baseColors;
};

/**
 * Lerp a layer's instance colours toward the ground colour by `fade`
 * (1 = fully settled ink, 0 = dissolved into the surface).
 *
 * @param {object} layer
 * @param {number} fade
 * @returns {void}
 */
const applyFade = (layer, fade) => {
    for (let glyph = 0; glyph < 10; glyph += 1) {
        const mesh = layer.meshes[glyph];

        if (!mesh.instanceColor) {
            continue;
        }

        for (let slot = 0; slot < mesh.count; slot += 1) {
            const colorSlot = (glyph * MESH_CAPACITY + slot) * 3;
            const baseSlot = colorSlot;

            mesh.instanceColor.array[colorSlot] = layer.baseColors[baseSlot] * fade + groundColor.r * (1 - fade);
            mesh.instanceColor.array[colorSlot + 1] = layer.baseColors[baseSlot + 1] * fade + groundColor.g * (1 - fade);
            mesh.instanceColor.array[colorSlot + 2] = layer.baseColors[baseSlot + 2] * fade + groundColor.b * (1 - fade);
        }

        mesh.instanceColor.needsUpdate = true;
    }
};

/**
 * Build one layer: ten instanced meshes (one per glyph, so the glyph atlas
 * needs no shader patching) sharing one material across the whole stack.
 *
 * @returns {object}
 */
const buildLayer = () => {
    const group = new three.Group();
    const meshes = [];

    for (let glyph = 0; glyph < 10; glyph += 1) {
        const mesh = new three.InstancedMesh(tileGeometry[glyph], sharedMaterial, MESH_CAPACITY);

        mesh.count = 0;
        mesh.frustumCulled = false;
        group.add(mesh);
        meshes.push(mesh);
    }

    return { group, meshes, baseColors: new Float32Array(10 * MESH_CAPACITY * 3), baseTint: 1, index: 0, dropStart: 0 };
};

/**
 * Pre-fill the stack at settled heights so the first frame is already
 * sediment, with the bottom layer beginning its fade.
 *
 * @returns {void}
 */
const buildStack = () => {
    stackOffset = 0.4;
    nextLayerIndex = LAYER_COUNT;
    layers = [];

    const now = performance.now();

    for (let index = 0; index < LAYER_COUNT; index += 1) {
        const layer = buildLayer();

        refillLayer(layer, index);
        // Pre-filled layers are already settled; only recycled ones drop in.
        layer.dropStart = now - DROP_DURATION_MS;
        layer.group.position.y = restY(index);
        scene.add(layer.group);
        layers.push(layer);
    }
};

/**
 * Retire a layer below the floor: reset it as the newest layer on top.
 *
 * @param {object} layer
 * @returns {void}
 */
const recycleLayer = (layer) => {
    refillLayer(layer, nextLayerIndex);
    nextLayerIndex += 1;
};

/**
 * Advance the stack one frame: the conveyor drifts down, layers fading as
 * they pass the floor, the newest dropping in from above.
 *
 * @param {number} now
 * @returns {void}
 */
const updateStack = (now) => {
    if (!scene) {
        return;
    }

    const dt = Math.min(50, Math.max(0, now - lastTickAt));

    lastTickAt = now;
    stackOffset += dt / SPAWN_INTERVAL_MS;

    for (const layer of layers) {
        const depth = layer.index - stackOffset;

        if (depth < -FLOOR_SINK_SLOTS) {
            recycleLayer(layer);
        }

        const rest = restY(layer.index);
        const sinceDrop = now - layer.dropStart;
        const dropT = Math.min(1, sinceDrop / DROP_DURATION_MS);
        const dropFrom = rest + DROP_HEIGHT_SLOTS * LAYER_SPACING;

        let y = rest;

        if (dropT < 1) {
            y = dropFrom + (rest - dropFrom) * easeOutCubic(dropT);
            y += Math.sin(dropT * Math.PI * 4) * 0.02 * (1 - dropT);
        }

        layer.group.position.y = y;

        // Settled layers keep their refill colours; only layers below the
        // floor need their colours lerped toward the ground.
        if (rest < 0) {
            applyFade(layer, Math.min(1, Math.max(0, 1 + rest / (FLOOR_SINK_SLOTS * LAYER_SPACING))));
        }
    }
};

/**
 * Build the scene: low-oblique camera looking across the stack, fog fading
 * the far end into the hero's own ground colour.
 *
 * @param {number} width
 * @param {number} height
 * @returns {void}
 */
const buildScene = (width, height) => {
    scene = new three.Scene();
    scene.fog = new three.Fog(tokens.ground, 8, 16);
    groundColor = new three.Color(tokens.ground);

    camera = new three.PerspectiveCamera(FOV, width / Math.max(1, height), 0.1, 100);
    camera.position.set(0, CAMERA_Y, 9.5);
    camera.lookAt(0, LOOK_AT_Y, 0);

    renderer = new three.WebGLRenderer({ alpha: true, antialias: true });
    renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
    renderer.setSize(width, height);
    stage.value.appendChild(renderer.domElement);

    const atlasCanvas = buildAtlasCanvas();

    if (atlasCanvas) {
        atlasTexture = new three.CanvasTexture(atlasCanvas);
        atlasTexture.colorSpace = three.SRGBColorSpace;
        sharedMaterial = new three.MeshBasicMaterial({
            map: atlasTexture,
            transparent: true,
            opacity: BASE_OPACITY,
            depthWrite: false,
        });
        buildGeometries();
        buildStack();
    }
};

/**
 * Fit the renderer to the host element; rebuild the digit layout when the
 * width-derived column count changes. Without an active loop, repaint —
 * three's setSize clears the drawing buffer, which would otherwise blank a
 * static (reduced-motion) frame.
 *
 * @returns {void}
 */
const resize = () => {
    if (!renderer || !camera || !host.value) {
        return;
    }

    const width = Math.max(1, host.value.clientWidth);
    const height = Math.max(1, host.value.clientHeight);
    const nextColumns = deriveColumns();
    const layoutChanged = nextColumns !== columns;

    columns = nextColumns;
    camera.aspect = width / Math.max(1, height);
    camera.updateProjectionMatrix();
    renderer.setSize(width, height);

    if (layoutChanged) {
        for (const layer of layers) {
            refillLayer(layer, layer.index);
        }
    }

    if (!rafActive && scene && layers.length > 0) {
        updateStack(performance.now());
        renderer.render(scene, camera);
    }
};

/**
 * @param {number} timestamp
 * @returns {void}
 */
const tick = (timestamp) => {
    if (stopped || disposed) {
        return;
    }

    updateStack(timestamp);
    renderer.render(scene, camera);

    frame = requestAnimationFrame(tick);
};

/**
 * Render a single settled frame (reduced motion / hidden-tab resume).
 *
 * @returns {void}
 */
const renderStaticFrame = () => {
    updateStack(performance.now());
    renderer.render(scene, camera);
};

/**
 * @returns {void}
 */
const startLoop = () => {
    if (stopped || disposed || rafActive || document.hidden) {
        return;
    }

    rafActive = true;
    lastTickAt = performance.now();
    frame = requestAnimationFrame(tick);
};

/**
 * @returns {void}
 */
const stopLoop = () => {
    rafActive = false;
    cancelAnimationFrame(frame);
};

/**
 * Release every GPU resource this component created.
 *
 * @returns {void}
 */
const disposeScene = () => {
    for (const layer of layers) {
        for (const mesh of layer.meshes) {
            mesh.dispose();
        }
    }

    sharedMaterial?.dispose();
    tileGeometry.forEach((geometry) => geometry.dispose());
    atlasTexture?.dispose();
    layers = [];
    tileGeometry = [];
    sharedMaterial = null;
    atlasTexture = null;
};

/** @returns {void} */
const handleVisibility = () => {
    if (document.hidden) {
        stopLoop();

        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        renderStaticFrame();

        return;
    }

    startLoop();
};

onMounted(async () => {
    if (!host.value || !stage.value) {
        return;
    }

    tokens = readTokens(stage.value);
    stopped = false;

    // Lazy: only the landing page pays for three.
    three = await import('three');

    if (disposed) {
        return;
    }

    columns = deriveColumns();
    buildScene(Math.max(1, host.value.clientWidth), Math.max(1, host.value.clientHeight));

    observer = new ResizeObserver(resize);
    observer.observe(host.value);

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        renderStaticFrame();

        return;
    }

    startLoop();
    document.addEventListener('visibilitychange', handleVisibility);
});

onBeforeUnmount(() => {
    disposed = true;
    stopped = true;
    stopLoop();
    observer?.disconnect();
    document.removeEventListener('visibilitychange', handleVisibility);
    disposeScene();
    renderer?.dispose();
    renderer?.forceContextLoss();
});
</script>

<template>
    <div ref="host" class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <div ref="stage" class="absolute inset-0" />
    </div>
</template>

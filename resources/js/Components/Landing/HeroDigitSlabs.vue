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
const GRID_COLUMNS = 26;
const GRID_ROWS = 12;
/** World size of one digit quad. */
const COL_W = 0.28;
const ROW_D = 0.3;
/** Quiet ground fraction on the left, under the headline. */
const SPARSE_FROM = 0.55;
const BASE_OPACITY = 0.9;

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
let tokens = { ink: '#fafaf8', ground: '#14161a' };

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
 * Bake the digit atlas: ten tiles of one texture, drawn in the ink colour
 * with a transparent background so the surface shows through between glyphs.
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
    ctx.fillStyle = tokens.ink;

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
 * Rest height of a stack slot. The whole conveyor drifts down at one slot
 * per spawn interval, so the stack never grows.
 *
 * @param {number} index
 * @returns {number}
 */
const restY = (index) => (index - stackOffset) * LAYER_SPACING;

const easeOutCubic = (t) => 1 - (1 - t) ** 3;

/**
 * (Re)fill a layer with fresh digits at a given slot.
 *
 * @param {{ group: object, meshes: object[], material: object, baseTint: number, index: number, dropStart: number }} layer
 * @param {number} index
 * @returns {void}
 */
const refillLayer = (layer, index) => {
    layer.index = index;
    layer.dropStart = performance.now();
    layer.baseTint = 0.8 + Math.random() * 0.2;

    const instances = buildLayerInstances({
        columns: GRID_COLUMNS,
        rows: GRID_ROWS,
        sparseFrom: SPARSE_FROM,
    });
    const counts = new Array(10).fill(0);
    const color = new three.Color(tokens.ink);
    const ink = { r: color.r, g: color.g, b: color.b };

    for (const instance of instances) {
        counts[instance.glyphIndex] += 1;
    }

    for (let glyph = 0; glyph < 10; glyph += 1) {
        const mesh = layer.meshes[glyph];

        mesh.count = counts[glyph];
        mesh.instanceMatrix.needsUpdate = true;

        if (mesh.instanceColor) {
            mesh.instanceColor.needsUpdate = true;
        }
    }

    const fill = new Array(10).fill(0);
    const matrix = new three.Matrix4();

    for (const instance of instances) {
        const mesh = layer.meshes[instance.glyphIndex];
        const slot = fill[instance.glyphIndex];
        const x = (instance.col - GRID_COLUMNS / 2) * COL_W;
        const z = (instance.row - GRID_ROWS / 2) * ROW_D;

        matrix.makeTranslation(x, 0, z);
        mesh.setMatrixAt(slot, matrix);

        const tinted = new three.Color(tokens.ink).multiplyScalar(instance.tint * layer.baseTint);

        mesh.setColorAt(slot, tinted);
        fill[instance.glyphIndex] += 1;
    }
};

/**
 * Build one layer: a group of ten instanced meshes (one per glyph) sharing a
 * per-layer material whose opacity carries the fade.
 *
 * @returns {object}
 */
const buildLayer = () => {
    const group = new three.Group();
    const material = new three.MeshBasicMaterial({
        map: atlasTexture,
        transparent: true,
        opacity: BASE_OPACITY,
        depthWrite: false,
    });
    const capacity = GRID_COLUMNS * GRID_ROWS;
    const meshes = [];

    for (let glyph = 0; glyph < 10; glyph += 1) {
        const mesh = new three.InstancedMesh(tileGeometry[glyph], material, capacity);

        mesh.count = 0;
        mesh.frustumCulled = false;
        group.add(mesh);
        meshes.push(mesh);
    }

    return { group, meshes, material, baseTint: 1, index: 0, dropStart: 0 };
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

    for (let index = 0; index < LAYER_COUNT; index += 1) {
        const layer = buildLayer();

        refillLayer(layer, index);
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
        layer.material.opacity = BASE_OPACITY * Math.min(1, Math.max(0, 1 + rest / (FLOOR_SINK_SLOTS * LAYER_SPACING)));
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
    scene.fog = new three.Fog(tokens.ground, 10, 26);

    camera = new three.PerspectiveCamera(38, width / Math.max(1, height), 0.1, 100);
    camera.position.set(0, 4.2, 9.5);
    camera.lookAt(0, 1.2, 0);

    renderer = new three.WebGLRenderer({ alpha: true, antialias: true });
    renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
    renderer.setSize(width, height);
    stage.value.appendChild(renderer.domElement);

    const atlasCanvas = buildAtlasCanvas();

    if (atlasCanvas) {
        atlasTexture = new three.CanvasTexture(atlasCanvas);
        buildGeometries();
        buildStack();
    }
};

/**
 * Fit the renderer to the host element.
 *
 * @returns {void}
 */
const resize = () => {
    if (!renderer || !camera || !host.value) {
        return;
    }

    const width = Math.max(1, host.value.clientWidth);
    const height = Math.max(1, host.value.clientHeight);

    camera.aspect = width / Math.max(1, height);
    camera.updateProjectionMatrix();
    renderer.setSize(width, height);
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
    if (stopped || disposed || rafActive) {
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
        layer.material.dispose();
    }

    for (const geometry of tileGeometry) {
        geometry.dispose();
    }

    atlasTexture?.dispose();
    layers = [];
    tileGeometry = [];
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
});
</script>

<template>
    <div ref="host" class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <div ref="stage" class="absolute inset-0" />
    </div>
</template>

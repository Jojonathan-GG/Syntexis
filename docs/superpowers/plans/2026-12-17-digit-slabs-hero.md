# Digit Slabs Hero Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the landing hero's one-shot digit-field canvas with a perpetual Three.js animation of digit strata stacking and fading.

**Architecture:** One new Vue component (`HeroDigitSlabs.vue`) that lazy-imports `three` in `onMounted`, builds a scene of instanced digit quads stacked as layers, and runs a rAF loop: new layers drop in, settle, and the bottom layer sinks below a floor and fades via per-instance color toward the surface color. A small pure module (`layerLayout.js`) owns the per-layer digit layout math so it is testable without WebGL.

**Tech Stack:** Vue 3 SFC, Three.js (lazy-loaded), Vitest + @vue/test-utils, Vite.

**Spec:** `docs/superpowers/specs/2026-12-17-digit-slabs-hero-design.md`

## Global Constraints

- Follow existing component conventions: `<script setup>`, PHPDoc-style JSDoc comments, single-quoted strings, curly braces for all control structures, explicit JSDoc types like the current `HeroNumberField.vue`.
- The hero is the inverted surface: digits use `--background` token as ink on the `--foreground` ground, read off computed style exactly as `HeroNumberField.vue` does.
- `three` is the only new dependency; it must be imported dynamically (`await import('three')`) inside `onMounted`, never statically.
- Field stays `aria-hidden="true"` and `pointer-events-none`; no accent/rust layer — abstract monochrome only.
- `prefers-reduced-motion: reduce` → static settled stack, no rAF loop.
- Pause the loop on `document.hidden`; on unmount cancel rAF, disconnect observers, and dispose renderer/geometry/material/texture.
- Vitest tests live in `resources/js/Components/Landing/__tests__/` (matches `vitest.config.js` include: `resources/js/**/__tests__/**/*.test.js`). Run with `npx vitest run <path>`.
- After PHP changes: none expected. After any PHP file changes run `vendor/bin/pint --dirty --format agent` (not expected in this plan).

## Review Focus

- Lazy-load contract: `three` must never be statically imported or loaded on pages other than the landing hero — pinned by the dynamic-import test in Task 1.
- Cleanup: navigating away mid-animation must not leak rAF callbacks or WebGL contexts — pinned by the unmount test in Task 1.
- Reduced motion: no rAF frames scheduled — pinned in Task 1.
- Resize: shrinking/growing the hero must rebuild the layout without throwing or stacking layers off-grid — pinned by the layout-module test in Task 2 (columns derived from width).
- Hidden tab: no frames while `document.hidden` — review by inspection in Task 3 (no test: timer/rAF interplay in jsdom is brittle; reviewer verifies the visibilitychange handler cancels the loop).

---

### Task 1: Component skeleton — lazy mount, reduced motion, cleanup

**Files:**
- Create: `resources/js/Components/Landing/HeroDigitSlabs.vue`
- Test: `resources/js/Components/Landing/__tests__/HeroDigitSlabs.test.js`

**Interfaces:**
- Consumes: nothing from other tasks.
- Produces: `HeroDigitSlabs.vue` with default export; template root is `<div ref="host" class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">` containing a child `<div ref="stage" class="absolute inset-0">` that Three mounts its canvas into. Props: none (drop the old `onDark` prop — the hero is always the inverted surface; `HeroPanel.vue` passes no props to `HeroNumberField` today). Emits nothing.
- Produces (internal, for tests to assert): dynamic `import('three')` on mount; module-level-ish functions per the implementation.

- [ ] **Step 1: Write the failing test**

Test file mocks `three` (all classes the component touches become `vi.fn()`-backed stubs: `Scene`, `PerspectiveCamera`, `WebGLRenderer` (instance: `domElement` = a real `<canvas>`, `setSize`, `setPixelRatio`, `render`, `dispose`), `InstancedMesh`, `PlaneGeometry`, `MeshBasicMaterial`, `CanvasTexture`, `Fog`, `Color`, `Vector3`), and mocks `matchMedia` to `matches: false`. Four tests:

1. `mounts and lazy-imports three`: mount, await a flushed microtask (`await Promise.resolve()` a couple of times or `flushPromises`), assert `WebGLRenderer` was constructed and the host contains a `<canvas>` descendant.
2. `schedules an animation loop when motion is allowed`: stub `requestAnimationFrame` with `vi.fn()` returning 1; mount; assert rAF was called at least once after mounting + flush.
3. `renders a static stack under reduced motion`: re-stub `matchMedia` to `matches: true`; mount; assert `requestAnimationFrame` was not called and `WebGLRenderer.render` was called at least once (the static frame).
4. `disposes on unmount`: mount, flush, `unmount()`; assert `renderer.dispose` was called and `cancelAnimationFrame` was called.

Example skeleton:

```js
import { describe, expect, it, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';

const rendererStub = {
    domElement: document.createElement('canvas'),
    setPixelRatio: vi.fn(),
    setSize: vi.fn(),
    render: vi.fn(),
    dispose: vi.fn(),
};

vi.mock('three', () => ({
    Scene: class {},
    PerspectiveCamera: class {},
    WebGLRenderer: class { constructor() { return rendererStub; } },
    InstancedMesh: class {},
    PlaneGeometry: class {},
    MeshBasicMaterial: class {},
    CanvasTexture: class {},
    Fog: class {},
    Color: class { constructor() {} set() {} },
    Vector3: class {},
}));

import HeroDigitSlabs from '../HeroDigitSlabs.vue';
```

(Assertions as named above; restore `matchMedia`, `requestAnimationFrame`, `cancelAnimationFrame` stubs in `beforeEach`/`afterEach`.)

- [ ] **Step 2: Run test to verify it fails**

Run: `npx vitest run resources/js/Components/Landing/__tests__/HeroDigitSlabs.test.js`
Expected: FAIL — cannot resolve `../HeroDigitSlabs.vue`.

- [ ] **Step 3: Implement the component skeleton**

`HeroDigitSlabs.vue`: `<script setup>` with `onMounted` doing: read CSS custom properties off the stage element (`--background`, `--foreground`) via `getComputedStyle`; check `prefers-reduced-motion`; `const THREE = await import('three');` then build scene, low-oblique `PerspectiveCamera`, `WebGLRenderer` (alpha: true, antialias: true) appended to the `stage` element; start rAF loop unless reduced motion (then render exactly one settled frame). `onBeforeUnmount` does full cleanup. ResizeObserver on the host resizes the renderer. Keep the render/update internals minimal here — Task 2 fills the layer machinery.

- [ ] **Step 4: Run test to verify it passes**

Run: `npx vitest run resources/js/Components/Landing/__tests__/HeroDigitSlabs.test.js`
Expected: PASS (4 tests).

- [ ] **Step 5: Commit**

```bash
git add resources/js/Components/Landing/HeroDigitSlabs.vue resources/js/Components/Landing/__tests__/HeroDigitSlabs.test.js
git commit -m "feat(landing): add HeroDigitSlabs component skeleton with lazy three import"
```

---

### Task 2: Layer layout module + stack animation

**Files:**
- Create: `resources/js/Components/Landing/layerLayout.js`
- Modify: `resources/js/Components/Landing/HeroDigitSlabs.vue`
- Test: `resources/js/Components/Landing/__tests__/layerLayout.test.js`

**Interfaces:**
- Consumes: nothing.
- Produces (used by the component and its tests):

```js
/**
 * Build the digit instances for one layer plane.
 *
 * @param {{ columns: number, rows: number, sparseFrom: number, densityBoost: number }} options
 *   columns: digit columns across the plane; rows: digit rows along depth.
 *   sparseFrom: fraction (0–1) of columns at which the field begins (columns
 *   before it are empty — the quiet ground under the headline). Density of
 *   digits ramps linearly from `sparseFrom` to the right edge.
 * @returns {Array<{ col: number, row: number, glyphIndex: number, tint: number }>}
 *   One entry per rendered digit; `glyphIndex` is 0–9, `tint` a 0.55–0.85
 *   multiplier for the layer's per-layer base tint.
 */
export function buildLayerInstances(options)
```

Also `export const LAYER_COUNT = 12;` and `export const LAYER_SPACING = 0.55;` (world units) used by the component.

- [ ] **Step 1: Write the failing test**

`layerLayout.test.js` (pure unit, no mocks):

1. `keeps the left ground quiet`: with `columns: 60, rows: 8, sparseFrom: 0.4`, every returned instance has `col >= 24` (0.4 × 60).
2. `ramps digit density toward the right`: across the whole result, left-half density (instances per available cell) is strictly less than right-half density.
3. `assigns valid glyph indices and tints`: every `glyphIndex` is an integer 0–9 and `0.55 <= tint <= 0.85`.
4. `scales with the grid`: `columns: 30` yields a result that fits in 30 columns; `columns: 10, sparseFrom: 0.4` still returns at least one instance.

- [ ] **Step 2: Run test to verify it fails**

Run: `npx vitest run resources/js/Components/Landing/__tests__/layerLayout.test.js`
Expected: FAIL — module not found.

- [ ] **Step 3: Implement `layerLayout.js`**

Implement per the JSDoc contract. Density: probability of a digit in column c is `minTint-free` linear ramp from ~0.35 at `sparseFrom` to ~0.95 at the right edge; `glyphIndex = Math.floor(Math.random() * 10)`; `tint = 0.55 + Math.random() * 0.3`.

- [ ] **Step 4: Run test to verify it passes**

Run: `npx vitest run resources/js/Components/Landing/__tests__/layerLayout.test.js`
Expected: PASS (4 tests).

- [ ] **Step 5: Wire the stack animation into `HeroDigitSlabs.vue`**

In the component: build one glyph-atlas `CanvasTexture` at mount (10 tiles, digits 0–9 in JetBrains Mono 500 weight, ink color from the `--background` token, transparent tile background); one `InstancedMesh` per layer plane built from `buildLayerInstances` (each layer gets its own instance layout and a per-layer base tint multiplier of 0.8–1.0, material `MeshBasicMaterial` with the atlas map, transparent). Maintain a stack of ~`LAYER_COUNT` layers spaced `LAYER_SPACING` apart: on loop start, pre-fill the stack at settled heights with the bottom layer already fading; every ~1.6 s spawn a new layer above the top, animate it dropping to its slot with cubic ease-out over ~0.9 s plus a ≤0.02-unit settle jitter; every frame, sink the bottom layer below the floor (y decreasing past the camera's fog range) while multiplying its instances' colors toward the surface ground color via `instanceColor` so it fades out; when fully faded, recycle that layer object as the next spawn. Update per-instance colors by writing to each mesh's `instanceColor` buffer and flagging `needsUpdate`. Respect the existing reduced-motion, visibility-pause, and cleanup rules from Task 1.

- [ ] **Step 6: Run all component tests to verify nothing regressed**

Run: `npx vitest run resources/js/Components/Landing/__tests__/`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add resources/js/Components/Landing/layerLayout.js resources/js/Components/Landing/__tests__/layerLayout.test.js resources/js/Components/Landing/HeroDigitSlabs.vue
git commit -m "feat(landing): digit slab stack animation in HeroDigitSlabs"
```

---

### Task 3: Swap into the hero and remove the old field

**Files:**
- Modify: `resources/js/Components/Landing/HeroPanel.vue:2-3,12`
- Delete: `resources/js/Components/Landing/HeroNumberField.vue`
- Install: `three` (`npm install three`)

**Interfaces:**
- Consumes: `HeroDigitSlabs.vue` default export from Tasks 1–2 (no props).
- Produces: hero renders `HeroDigitSlabs` in place of `HeroNumberField`; nothing else references `HeroNumberField` (grep-verified).

- [ ] **Step 1: Install three**

Run: `npm install three`
Expected: `three` appears in `package.json` `dependencies`; no peer errors.

- [ ] **Step 2: Swap the component**

In `HeroPanel.vue`: replace the `HeroNumberField` import with `HeroDigitSlabs` and the `<HeroNumberField />` usage with `<HeroDigitSlabs />`. Scrim, copy, and buttons untouched.

- [ ] **Step 3: Verify no stale references and build**

Run: `grep -rn "HeroNumberField" resources/js || echo CLEAN`
Expected: `CLEAN`.

Run: `npm run build`
Expected: build succeeds; `three` lands in a lazily-loaded chunk (check the Vite output shows a separate chunk, not merged into the main entry).

Run: `npx vitest run resources/js/Components/Landing/__tests__/`
Expected: PASS.

- [ ] **Step 4: Visual check in the browser**

Run the dev server and view the landing page (`php artisan serve` + `npm run dev` if not running, or the site URL from the Boost `get-absolute-url` tool). Confirm: stack of digit strata visible on the right, left quiet under the headline, bottom layer continually fading, new layers dropping in, no rust/accent digits, headline legible over the scrim. Delete this plan's visual notes if the layer cadence needs tuning — cadence constants live at the top of `HeroDigitSlabs.vue`.

- [ ] **Step 5: Commit**

```bash
git add package.json package-lock.json resources/js/Components/Landing/HeroPanel.vue resources/js/Components/Landing/HeroNumberField.vue
git commit -m "feat(landing): replace HeroNumberField with three.js digit slabs"
```

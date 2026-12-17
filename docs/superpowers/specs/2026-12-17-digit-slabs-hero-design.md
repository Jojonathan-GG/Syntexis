# Digit Slabs Hero — Design (small change)

**Date:** 2026-12-17
**Status:** Approved in conversation

## Intent & why

Replace the landing hero's one-shot 2D digit-field animation (`HeroNumberField.vue` — scramble that resolves into a bar chart, then stops) with a perpetual Three.js animation: strata of digits stacking upward, bottom layers sinking and fading away, new layers landing on top. The hero's claim is structure-in-the-mess; a perpetual sediment keeps that story alive without a scripted ending.

## Decisions made with the partner

- Approach: **digit slabs** (out of: floating sheets, extruded glyph terrain) — each layer is a wide horizontal plane of small digit quads; camera low and oblique; fog fades the far end.
- **Abstract, monochrome** — no rust "insight" layer, no silhouette narrative.
- `three` may be added as a dependency, **lazy-loaded** on the landing page only.

## The animation

- Each layer: a single `InstancedMesh` of digit quads using a glyph-atlas texture (digits 0–9 baked from JetBrains Mono onto a canvas at runtime), laid flat like print.
- Loop: every ~1.5–2 s a new layer drops in from above and settles (ease-out, slight jitter); layers have varied tints/opacities so strata read individually; the bottom layer continually sinks below an invisible floor and fades out; ~10–14 layers visible at any time.
- Stack never grows; the loop is endless.
- Left ~40% of the field stays sparse: digit density ramps toward the right, keeping the existing scrim and headline on quiet ground.
- Camera: low, oblique, looking across the stack; `THREE.Fog` matching the hero surface for depth falloff.

## Engineering constraints

- New `HeroDigitSlabs.vue` replaces `HeroNumberField.vue` in `HeroPanel.vue`; same mount slot, same token-reading pattern (`--background` off computed style; the hero is the inverted surface).
- `three` loaded via dynamic `import()` inside `onMounted` so only the landing page pays ~150 KB gzipped.
- `prefers-reduced-motion: reduce` → render a static settled stack, no loop (same policy as the current component).
- Pause on `document.hidden`; full cleanup (renderer, geometries, material, texture, rAF, observers) on unmount.
- Flat textured quads + instancing → a handful of draw calls; mobile-safe.

## Non-goals / anti-goals

- No rust accent layer, no bar-chart silhouette, no text interaction (field stays `aria-hidden`, `pointer-events-none`).
- No new dependency beyond `three`; no change to the rest of the hero (scrim, copy, buttons untouched).

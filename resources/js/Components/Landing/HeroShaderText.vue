<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * The hero headline, painted by a fragment shader.
 *
 * The glyphs are rasterised to an offscreen 2D canvas (so the real font, weight
 * and tracking are used), uploaded as a mask texture, and a WebGL pass fills
 * them with slow horizontal noise bands in the accent and ink tokens. It reads
 * as data settling into a headline — the same idea as the number field behind
 * it, one layer up.
 *
 * Falls back to ordinary text when WebGL is unavailable, and renders a single
 * static frame under prefers-reduced-motion.
 */
const props = defineProps({
    /** Headline lines; each is drawn and mask-composited separately. */
    lines: { type: Array, required: true },
    /** Font shorthand pieces, mirrored from the heading it replaces. */
    fontWeight: { type: Number, default: 800 },
});

const host = ref(null);
const canvas = ref(null);

let gl = null;
let program = null;
let buffer = null;
let texture = null;
let resizeObserver = null;
let frame = 0;
let startedAt = 0;
let stopped = false;

const VERTEX_SHADER = `
attribute vec2 a_position;
varying vec2 v_uv;

void main() {
    v_uv = vec2(a_position.x * 0.5 + 0.5, 0.5 - a_position.y * 0.5);
    gl_Position = vec4(a_position, 0.0, 1.0);
}
`;

const FRAGMENT_SHADER = `
precision mediump float;

varying vec2 v_uv;

uniform sampler2D u_mask;
uniform float u_time;
uniform vec3 u_ink;
uniform vec3 u_accent;
uniform float u_animate;

// Hash-based value noise: cheap, no lookup tables.
float hash(vec2 p) {
    return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453);
}

float noise(vec2 p) {
    vec2 i = floor(p);
    vec2 f = fract(p);
    vec2 u = f * f * (3.0 - 2.0 * f);

    return mix(
        mix(hash(i), hash(i + vec2(1.0, 0.0)), u.x),
        mix(hash(i + vec2(0.0, 1.0)), hash(i + vec2(1.0, 1.0)), u.x),
        u.y
    );
}

void main() {
    // Glyph coverage from the rasterised text.
    float mask = texture2D(u_mask, v_uv).a;

    if (mask < 0.01) {
        discard;
    }

    float t = u_time * u_animate;

    // Two noise fields at different scales drift against each other, so bands
    // stretch and fold rather than sliding uniformly.
    float broad = noise(vec2(v_uv.x * 3.0 - t * 0.18, v_uv.y * 1.6 + t * 0.05));
    float fine = noise(vec2(v_uv.x * 9.0 - t * 0.35, v_uv.y * 5.0 + t * 0.09));

    float bands = smoothstep(0.30, 0.72, broad * 0.75 + fine * 0.35);

    // A sweep that crosses the headline once every few seconds.
    float sweep = smoothstep(0.55, 0.95, sin(v_uv.x * 3.14159 - t * 0.55) * 0.5 + 0.5);

    float accentMix = clamp(bands * 0.85 + sweep * 0.35, 0.0, 1.0);

    vec3 color = mix(u_ink, u_accent, accentMix);

    // Slight vertical falloff keeps the top of the glyphs from blowing out.
    color *= mix(0.92, 1.0, 1.0 - v_uv.y);

    gl_FragColor = vec4(color, mask);
}
`;

/**
 * Compile one shader stage, returning null on failure.
 *
 * @param {number} type
 * @param {string} source
 * @returns {WebGLShader|null}
 */
const compile = (type, source) => {
    const shader = gl.createShader(type);

    if (!shader) {
        return null;
    }

    gl.shaderSource(shader, source);
    gl.compileShader(shader);

    if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
        gl.deleteShader(shader);

        return null;
    }

    return shader;
};

/**
 * Read the theme tokens as normalised RGB for the shader.
 *
 * @returns {{ ink: [number, number, number], accent: [number, number, number] }}
 */
const readTokens = () => {
    const styles = getComputedStyle(host.value);
    const toRgb = (value, fallback) => {
        const probe = document.createElement('span');
        probe.style.color = value.trim() || fallback;
        document.body.appendChild(probe);
        const resolved = getComputedStyle(probe).color;
        probe.remove();

        const parts = resolved.match(/[\d.]+/g) ?? ['0', '0', '0'];

        return [Number(parts[0]) / 255, Number(parts[1]) / 255, Number(parts[2]) / 255];
    };

    return {
        ink: toRgb(styles.getPropertyValue('--background'), '#fafaf8'),
        accent: toRgb(styles.getPropertyValue('--accent'), '#d6462f'),
    };
};

/**
 * Rasterise the headline lines into a 2D canvas to use as the glyph mask.
 *
 * @param {number} width CSS pixels
 * @param {number} height CSS pixels
 * @param {number} ratio device pixel ratio
 * @returns {HTMLCanvasElement}
 */
const rasteriseMask = (width, height, ratio) => {
    const scratch = document.createElement('canvas');

    scratch.width = Math.max(1, Math.round(width * ratio));
    scratch.height = Math.max(1, Math.round(height * ratio));

    const ctx = scratch.getContext('2d');
    ctx.scale(ratio, ratio);

    const styles = getComputedStyle(host.value);
    const fontSize = parseFloat(styles.fontSize) || 48;
    const lineHeight = parseFloat(styles.lineHeight) || fontSize * 1.02;
    const letterSpacing = styles.letterSpacing === 'normal' ? '0px' : styles.letterSpacing;

    ctx.font = `${props.fontWeight} ${fontSize}px ${styles.fontFamily}`;
    ctx.fillStyle = '#fff';
    ctx.textBaseline = 'top';

    if ('letterSpacing' in ctx) {
        ctx.letterSpacing = letterSpacing;
    }

    props.lines.forEach((line, index) => {
        ctx.fillText(line, 0, index * lineHeight);
    });

    return scratch;
};

/**
 * Build the mask texture from the current layout.
 *
 * @returns {void}
 */
const uploadMask = () => {
    const element = host.value;

    if (!element || !gl) {
        return;
    }

    const rect = element.getBoundingClientRect();

    if (rect.width === 0 || rect.height === 0) {
        return;
    }

    const ratio = Math.min(window.devicePixelRatio || 1, 2);

    canvas.value.width = Math.round(rect.width * ratio);
    canvas.value.height = Math.round(rect.height * ratio);
    canvas.value.style.width = `${rect.width}px`;
    canvas.value.style.height = `${rect.height}px`;

    gl.viewport(0, 0, canvas.value.width, canvas.value.height);

    const mask = rasteriseMask(rect.width, rect.height, ratio);

    gl.bindTexture(gl.TEXTURE_2D, texture);
    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, mask);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
};

/**
 * @param {number} time seconds
 * @param {number} animate 1 → running, 0 → frozen
 * @returns {void}
 */
const render = (time, animate) => {
    if (!gl || !program) {
        return;
    }

    const { ink, accent } = readTokens();

    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT);

    gl.useProgram(program);
    gl.uniform1f(gl.getUniformLocation(program, 'u_time'), time);
    gl.uniform3fv(gl.getUniformLocation(program, 'u_ink'), ink);
    gl.uniform3fv(gl.getUniformLocation(program, 'u_accent'), accent);
    gl.uniform1f(gl.getUniformLocation(program, 'u_animate'), animate);

    gl.activeTexture(gl.TEXTURE0);
    gl.bindTexture(gl.TEXTURE_2D, texture);
    gl.uniform1i(gl.getUniformLocation(program, 'u_mask'), 0);

    gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
    gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
};

/**
 * @param {number} timestamp
 * @returns {void}
 */
const tick = (timestamp) => {
    if (stopped) {
        return;
    }

    render((timestamp - startedAt) / 1000, 1);
    frame = requestAnimationFrame(tick);
};

/**
 * One-time GL setup.
 *
 * @returns {boolean}
 */
const setup = () => {
    const context = canvas.value.getContext('webgl', {
        alpha: true,
        premultipliedAlpha: false,
        antialias: true,
    });

    if (!context) {
        return false;
    }

    gl = context;

    const vertex = compile(gl.VERTEX_SHADER, VERTEX_SHADER);
    const fragment = compile(gl.FRAGMENT_SHADER, FRAGMENT_SHADER);

    if (!vertex || !fragment) {
        return false;
    }

    program = gl.createProgram();
    gl.attachShader(program, vertex);
    gl.attachShader(program, fragment);
    gl.linkProgram(program);

    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
        return false;
    }

    buffer = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
    gl.bufferData(
        gl.ARRAY_BUFFER,
        new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]),
        gl.STATIC_DRAW,
    );

    const position = gl.getAttribLocation(program, 'a_position');
    gl.enableVertexAttribArray(position);
    gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0);

    texture = gl.createTexture();
    gl.enable(gl.BLEND);
    gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);

    return true;
};

onMounted(async () => {
    if (!setup()) {
        // No WebGL: the fallback text stays visible and the canvas is hidden.
        canvas.value?.classList.add('is-unavailable');

        return;
    }

    // Wait for webfonts, or the mask is rasterised in the fallback face.
    if (document.fonts?.ready) {
        try {
            await document.fonts.ready;
        } catch {
            // Proceed with whatever face is available.
        }
    }

    const element = host.value;

    if (!element) {
        return;
    }

    element.classList.add('is-live');
    uploadMask();

    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (reduced) {
        render(2.4, 0);
    } else {
        startedAt = performance.now();
        frame = requestAnimationFrame(tick);
    }

    resizeObserver = new ResizeObserver(() => {
        uploadMask();

        if (reduced) {
            render(2.4, 0);
        }
    });
    resizeObserver.observe(element);
});

onBeforeUnmount(() => {
    stopped = true;
    cancelAnimationFrame(frame);
    resizeObserver?.disconnect();

    if (gl) {
        gl.deleteTexture(texture);
        gl.deleteBuffer(buffer);
        gl.deleteProgram(program);
    }
});
</script>

<template>
    <span ref="host" class="shader-head">
        <!-- The real headline: announced, selectable, and the fallback artwork. -->
        <span class="shader-head__text">
            <span v-for="(line, index) in lines" :key="index" class="shader-head__line">{{ line }}</span>
        </span>

        <canvas ref="canvas" class="shader-head__canvas" aria-hidden="true" />
    </span>
</template>

<style scoped>
.shader-head {
    position: relative;
    display: inline-block;
}

.shader-head__text {
    display: block;
}

.shader-head__line {
    display: block;
}

.shader-head__canvas {
    position: absolute;
    inset: 0;
    display: none;
}

/* Once the mask is uploaded the canvas paints the glyphs, so the text recedes. */
.shader-head.is-live .shader-head__canvas {
    display: block;
}

.shader-head.is-live .shader-head__text {
    visibility: hidden;
}

.shader-head__canvas.is-unavailable {
    display: none;
}
</style>

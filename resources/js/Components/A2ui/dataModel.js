/**
 * JSON Pointer access over a surface data model.
 *
 * The data model is a plain object whose top-level keys are node ids, so a
 * patch returned by an action looks like `{ "/n1/alerts/0/status": "acknowledged" }`.
 *
 * Pure functions only: no Vue, no DOM, so the renderer's trickiest logic is
 * testable without mounting a component.
 */

const INDEX = /^\d+$/;

function decodeToken(token) {
    return token.replace(/~1/g, '/').replace(/~0/g, '~');
}

function parsePointer(pointer) {
    if (typeof pointer !== 'string' || !pointer.startsWith('/')) {
        return null;
    }

    return pointer.slice(1).split('/').map(decodeToken);
}

function isObject(value) {
    return value !== null && typeof value === 'object';
}

function arrayIndex(container, token) {
    if (!INDEX.test(token)) {
        return null;
    }

    const index = Number(token);

    return Number.isInteger(index) && index >= 0 && index < container.length ? index : null;
}

export function getPointer(model, pointer) {
    const tokens = parsePointer(pointer);

    if (tokens === null) {
        return undefined;
    }

    let current = model;

    for (const token of tokens) {
        if (!isObject(current)) {
            return undefined;
        }

        if (Array.isArray(current)) {
            const index = arrayIndex(current, token);

            if (index === null) {
                return undefined;
            }

            current = current[index];

            continue;
        }

        if (!Object.prototype.hasOwnProperty.call(current, token)) {
            return undefined;
        }

        current = current[token];
    }

    return current;
}

export function setPointer(model, pointer, value) {
    const tokens = parsePointer(pointer);

    if (tokens === null || tokens.length === 0 || !isObject(model)) {
        return;
    }

    let current = model;

    for (let i = 0; i < tokens.length - 1; i += 1) {
        const token = tokens[i];

        if (Array.isArray(current)) {
            const index = arrayIndex(current, token);

            if (index === null) {
                return;
            }

            if (!isObject(current[index])) {
                current[index] = {};
            }

            current = current[index];

            continue;
        }

        if (!isObject(current[token])) {
            current[token] = {};
        }

        current = current[token];
    }

    const lastToken = tokens[tokens.length - 1];

    if (Array.isArray(current)) {
        const index = arrayIndex(current, lastToken);

        if (index === null) {
            return;
        }

        current[index] = value;

        return;
    }

    current[lastToken] = value;
}

export function applyPatch(model, patch) {
    if (!isObject(patch)) {
        return;
    }

    Object.entries(patch).forEach(([pointer, value]) => {
        setPointer(model, pointer, value);
    });
}

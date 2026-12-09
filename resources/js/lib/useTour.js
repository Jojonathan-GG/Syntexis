import { computed, reactive } from 'vue';
import { tourSteps } from './tour-steps';

const STORAGE_PREFIX = 'syntexis-tour';
const FIRST_VISIT_KEY = 'syntexis-tour-auto';

const state = reactive({
    open: false,
    index: 0,
    userId: null,
    completed: false,
    dismissed: false,
    pending: null,
    armedPath: null,
});

const current = computed(() => tourSteps[state.index] ?? null);
const isLast = computed(() => state.index >= tourSteps.length - 1);

function storageKey() {
    return `${STORAGE_PREFIX}:${state.userId ?? 'guest'}`;
}

function clamp(index) {
    return Math.min(Math.max(index, 0), tourSteps.length - 1);
}

function arm() {
    if (typeof window === 'undefined') {
        return;
    }

    state.armedPath = window.location.pathname;
}

function persist() {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(
            storageKey(),
            JSON.stringify({
                index: state.index,
                completed: state.completed,
                dismissed: state.dismissed,
            })
        );
    } catch {
        // Storage can be unavailable (private mode); the tour still works in-memory.
    }
}

function restore() {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        const raw = window.localStorage.getItem(storageKey());

        if (!raw) {
            return;
        }

        const saved = JSON.parse(raw);

        state.index = clamp(Number(saved?.index) || 0);
        state.completed = Boolean(saved?.completed);
        state.dismissed = Boolean(saved?.dismissed);
    } catch {
        // Ignore malformed payloads and start from the beginning.
    }
}

export function useTour() {
    function setUser(userId) {
        const normalized = userId ?? null;

        if (state.userId === normalized) {
            return;
        }

        state.userId = normalized;
        state.index = 0;
        state.completed = false;
        state.dismissed = false;
        restore();
    }

    function start(index = null) {
        state.index = clamp(index ?? (state.completed ? 0 : state.index));
        state.completed = false;
        state.dismissed = false;
        state.open = true;
        arm();
        persist();
    }

    function next() {
        if (!state.open) {
            return;
        }

        if (isLast.value) {
            complete();

            return;
        }

        state.index = clamp(state.index + 1);
        arm();
        persist();
    }

    function prev() {
        if (!state.open) {
            return;
        }

        state.index = clamp(state.index - 1);
        arm();
        persist();
    }

    function complete() {
        state.completed = true;
        state.open = false;
        state.index = 0;
        state.armedPath = null;
        persist();
    }

    function dismiss() {
        state.dismissed = true;
        state.open = false;
        state.armedPath = null;
        persist();
    }

    function restart() {
        state.completed = false;
        state.dismissed = false;
        start(0);
    }

    /**
     * Auto-open the tour once per browser, unless the user finished or
     * dismissed it before.
     */
    function shouldAutoStart() {
        if (state.completed || state.dismissed) {
            return false;
        }

        try {
            return window.localStorage.getItem(FIRST_VISIT_KEY) !== 'started';
        } catch {
            return true;
        }
    }

    function markAutoStarted() {
        try {
            window.localStorage.setItem(FIRST_VISIT_KEY, 'started');
        } catch {
            // Ignore storage failures.
        }
    }

    return {
        state,
        steps: tourSteps,
        current,
        isLast,
        total: tourSteps.length,
        setUser,
        start,
        next,
        prev,
        complete,
        dismiss,
        restart,
        shouldAutoStart,
        markAutoStarted,
    };
}

/**
 * Test helper: clear module state between cases.
 */
export function resetTourState() {
    state.open = false;
    state.index = 0;
    state.userId = null;
    state.completed = false;
    state.dismissed = false;
    state.pending = null;
    state.armedPath = null;
}

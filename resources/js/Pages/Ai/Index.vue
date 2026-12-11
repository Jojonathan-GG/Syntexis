<script setup>
import { computed, nextTick, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import Renderer from '../../Components/A2ui/Renderer.vue';
import { parseFrames } from '../../Components/A2ui/chatStream';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';

const props = defineProps({
    configured: { type: Boolean, default: false },
    managed: { type: Object, default: null },
    digest: { type: Object, default: null },
    chatMessages: { type: Array, default: () => [] },
});

const messages = ref([...props.chatMessages]);
const surfaces = ref([]);
const input = ref('');
const streaming = ref(false);
const analyzing = ref(false);
const summary = ref(props.digest?.summary ?? '');
const error = ref('');
const scroller = ref(null);

const canSend = computed(() => input.value.trim().length > 0 && !streaming.value);

function readCookie(name) {
    const match = document.cookie.split('; ').find((cookie) => cookie.startsWith(`${name}=`));

    return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : '';
}

function requestHeaders() {
    return {
        'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream',
        'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'),
        'X-Requested-With': 'XMLHttpRequest',
    };
}

function scrollToBottom() {
    nextTick(() => {
        if (scroller.value) {
            scroller.value.scrollTop = scroller.value.scrollHeight;
        }
    });
}

async function consumeStream(response, onToken) {
    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';

    while (true) {
        const { done, value } = await reader.read();

        if (done) {
            break;
        }

        buffer += decoder.decode(value, { stream: true });

        const chunks = buffer.split(/\r?\n\r?\n/);
        buffer = chunks.pop() ?? '';

        for (const frame of parseFrames(chunks.join('\n\n') + '\n\n')) {
            if (frame.event === 'token' && frame.payload.delta) {
                onToken(frame.payload.delta);
            } else if (frame.event === 'surface' && frame.payload.surface) {
                surfaces.value = [...surfaces.value, frame.payload.surface];
            } else if (frame.event === 'error') {
                throw new Error(frame.payload.message ?? 'The copilot request failed.');
            }
        }
    }
}

let controller = null;

async function send() {
    const content = input.value.trim();

    if (!content || streaming.value) {
        return;
    }

    error.value = '';

    surfaces.value = [];

    const history = messages.value.map((message) => ({ role: message.role, content: message.content }));
    history.push({ role: 'user', content });

    messages.value.push({ role: 'user', content });
    messages.value.push({ role: 'assistant', content: '' });

    const assistant = messages.value[messages.value.length - 1];

    input.value = '';
    streaming.value = true;
    controller = new AbortController();
    scrollToBottom();

    try {
        const response = await fetch(route('ai.chat'), {
            method: 'POST',
            headers: requestHeaders(),
            body: JSON.stringify({ messages: history }),
            signal: controller.signal,
        });

        if (!response.ok) {
            let message = 'The copilot request failed.';
            try {
                const body = await response.json();
                message = body.message ?? body.error ?? message;
            } catch {
                // non-JSON error body: keep the generic message
            }
            throw new Error(message);
        }

        await consumeStream(response, (delta) => {
            assistant.content += delta;
            scrollToBottom();
        });

        if (!assistant.content && !error.value) {
            error.value = 'The AI provider returned an empty response. Check the model name and try again.';
            messages.value.pop();
        }
    } catch (exception) {
        if (exception.name !== 'AbortError') {
            error.value = exception.message;

            if (!assistant.content) {
                messages.value.pop();
            }
        }
    } finally {
        streaming.value = false;
        controller = null;
    }
}

function stop() {
    controller?.abort();
}

function newChat() {
    router.post(route('ai.chat.clear'), {}, {
        preserveScroll: true,
        onSuccess: () => {
            messages.value = [];
            surfaces.value = [];
            error.value = '';
        },
    });
}

async function analyze() {
    if (analyzing.value) {
        return;
    }

    analyzing.value = true;
    error.value = '';

    try {
        const response = await fetch(route('ai.analyze'), {
            method: 'POST',
            headers: requestHeaders(),
            body: JSON.stringify({}),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(data.error ?? 'Analysis failed.');
        }

        summary.value = data.summary ?? '';
    } catch (exception) {
        error.value = exception.message;
    } finally {
        analyzing.value = false;
    }
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Intelligence layer"
            title="AI Copilot"
            subtitle="Ask about your workspace, or generate a one-shot analysis across metrics, runs and alerts."
        >
            <template #actions>
                <div class="flex gap-2">
                    <Button variant="outline" :disabled="analyzing || streaming" @click="newChat">
                        <Icon name="plus" :size="15" />
                        New chat
                    </Button>
                    <Button v-if="configured" variant="outline" :disabled="analyzing || streaming" @click="analyze">
                        <Icon name="bolt" :size="15" />
                        {{ analyzing ? 'Analyzing...' : 'Analyze workspace' }}
                    </Button>
                </div>
            </template>
        </PageHeader>

        <div
            v-if="error"
            class="mb-4 flex items-start gap-2 rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"
        >
            <Icon name="alert" :size="16" class="mt-0.5" />
            <span>{{ error }}</span>
        </div>

        <Card v-if="!configured">
            <CardContent class="p-0">
                <EmptyState
                    v-if="managed?.disabled"
                    icon="shield"
                    title="Managed AI is disabled for this workspace"
                    description="This workspace opted out of managed AI. Add your own OpenAI-compatible provider, model and API key in the Admin console to use the copilot."
                >
                    <Button as-child>
                        <Link :href="route('admin.index')">
                            <Icon name="shield" :size="15" /> Open Admin console
                        </Link>
                    </Button>
                </EmptyState>
                <EmptyState
                    v-else
                    icon="sparkles"
                    title="AI Copilot is not configured"
                    description="An admin needs to add an OpenAI-compatible provider, model and API key in the Admin console."
                >
                    <Button as-child>
                        <Link :href="route('admin.index')">
                            <Icon name="shield" :size="15" /> Open Admin console
                        </Link>
                    </Button>
                </EmptyState>
            </CardContent>
        </Card>

        <template v-else>
            <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Card class="flex flex-col xl:col-span-2">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Workspace chat</CardTitle>
                    <p class="text-xs text-muted-foreground">The copilot can read metrics, alerts, datasets and pipeline runs.</p>
                </CardHeader>
                <CardContent class="flex flex-1 flex-col">
                    <div ref="scroller" class="max-h-[52vh] min-h-[320px] space-y-4 overflow-y-auto pr-1">
                        <div v-if="!messages.length" class="flex h-full min-h-[280px] flex-col items-center justify-center text-center">
                            <span class="mb-3 flex h-11 w-11 items-center justify-center rounded-md bg-accent/10 text-accent">
                                <Icon name="sparkles" :size="20" />
                            </span>
                            <p class="text-sm font-semibold">Ask your first question</p>
                            <p class="mt-1 max-w-sm text-xs text-muted-foreground">
                                Try “Which pipelines failed most recently?” or “Summarize this week's metrics.”
                            </p>
                        </div>

                        <div
                            v-for="(message, index) in messages"
                            :key="index"
                            class="flex gap-3"
                            :class="message.role === 'user' ? 'justify-end' : 'justify-start'"
                        >
                            <span
                                v-if="message.role !== 'user'"
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-accent/10 text-accent"
                            >
                                <Icon name="sparkles" :size="15" />
                            </span>
                            <div
                                class="max-w-[85%] whitespace-pre-wrap rounded-lg px-4 py-2.5 text-sm"
                                :class="message.role === 'user'
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted text-foreground'"
                            >
                                {{ message.content || (streaming ? '…' : '') }}
                            </div>
                            <div
                                v-if="message.role !== 'user' && index === messages.length - 1 && surfaces.length"
                                class="min-w-0 max-w-[85%] space-y-3"
                            >
                                <Renderer v-for="(surface, surfaceIndex) in surfaces" :key="surface.id + surfaceIndex" :surface="surface" />
                            </div>
                        </div>
                    </div>

                    <form class="mt-4 flex items-end gap-2 border-t border-border pt-4" @submit.prevent="send">
                        <textarea
                            v-model="input"
                            rows="2"
                            placeholder="Ask the copilot about your workspace..."
                            class="min-h-11 w-full resize-none rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none transition-[color,box-shadow] placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="streaming"
                            @keydown.enter.exact.prevent="send"
                        />
                        <Button v-if="streaming" type="button" variant="outline" @click="stop">
                            <Icon name="x" :size="16" />
                            Stop
                        </Button>
                        <Button v-else type="submit" :disabled="!canSend">
                            <Icon name="arrow-up" :size="16" />
                            Send
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <Card class="h-fit">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Workspace analysis</CardTitle>
                    <p class="text-xs text-muted-foreground">One-shot narrative across the whole workspace.</p>
                </CardHeader>
                <CardContent>
                    <div v-if="!summary" class="rounded-md border border-dashed border-border px-4 py-8 text-center text-xs text-muted-foreground">
                        Run an analysis to summarize key metrics, pipeline trends and open alerts.
                    </div>
                    <p v-else class="whitespace-pre-wrap text-sm leading-relaxed">{{ summary }}</p>
                </CardContent>
            </Card>
            </div>
            <p
                v-if="managed?.available && !managed?.disabled"
                class="mt-2 text-xs text-muted-foreground"
            >
                Managed AI: {{ managed.remaining_today }} / {{ managed.cap }} requests left today.
            </p>
        </template>
    </AppShell>
</template>

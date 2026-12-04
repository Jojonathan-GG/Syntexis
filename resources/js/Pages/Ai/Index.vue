<script setup>
import { computed, nextTick, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';

const props = defineProps({
    configured: { type: Boolean, default: false },
    digest: { type: Object, default: null },
});

const messages = ref([]);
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

        const chunks = buffer.split('\n\n');
        buffer = chunks.pop() ?? '';

        for (const chunk of chunks) {
            let event = 'message';
            const dataLines = [];

            for (const line of chunk.split('\n')) {
                if (line.startsWith('event:')) {
                    event = line.slice(6).trim();
                } else if (line.startsWith('data:')) {
                    dataLines.push(line.slice(5).trim());
                }
            }

            const data = dataLines.join('\n');

            if (event === 'token' && data) {
                try {
                    const parsed = JSON.parse(data);

                    if (parsed.delta) {
                        onToken(parsed.delta);
                    }
                } catch {
                    // Ignore malformed keep-alive frames.
                }
            } else if (event === 'error') {
                let message = 'The copilot request failed.';

                try {
                    message = JSON.parse(data).message ?? message;
                } catch {
                    // Keep the fallback message.
                }

                throw new Error(message);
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
            throw new Error(response.status === 422 ? 'AI is not configured yet.' : 'The copilot request failed.');
        }

        await consumeStream(response, (delta) => {
            assistant.content += delta;
            scrollToBottom();
        });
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
                <Button v-if="configured" variant="outline" :disabled="analyzing || streaming" @click="analyze">
                    <Icon name="bolt" :size="15" />
                    {{ analyzing ? 'Analyzing...' : 'Analyze workspace' }}
                </Button>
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

        <div v-else class="grid grid-cols-1 gap-4 xl:grid-cols-3">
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
    </AppShell>
</template>

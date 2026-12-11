<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import Icon from '@/Components/Ui/Icon.vue';

const tabs = [
    { id: 'queue', label: 'Queue', file: 'app/Http/Controllers/PipelineController.php' },
    { id: 'transaction', label: 'Transaction', file: 'app/Jobs/RunPipeline.php' },
    { id: 'metrics', label: 'Metrics', file: 'app/Jobs/RunPipeline.php' },
];

const snippets = {
    queue: [
        [{ t: '// app/Http/Controllers/PipelineController.php', c: 'lp-tok-com' }],
        [],
        [{ t: 'RunPipeline::', c: 'lp-tok-fn' }, { t: 'dispatch', c: 'lp-tok-fn' }, { t: '(' }],
        [{ t: '    $pipeline->id,' }],
        [{ t: '    $organization->id,' }],
        [{ t: ');' }],
        [],
        [{ t: '// Permintaan web selesai tanpa menunggu ingestion.', c: 'lp-tok-com' }],
    ],
    transaction: [
        [{ t: '// app/Jobs/RunPipeline.php', c: 'lp-tok-com' }],
        [],
        [{ t: 'DB::', c: 'lp-tok-fn' }, { t: 'transaction', c: 'lp-tok-fn' }, { t: '(function () use ($connector, $limit) {' }],
        [{ t: '    foreach ($connector->' }, { t: 'extract', c: 'lp-tok-fn' }, { t: '($connection, $source, $limit) as $record) {' }],
        [{ t: '        $buffer[] = [' }, { t: "'data'", c: 'lp-tok-str' }, { t: ' => $record[' }, { t: "'data'", c: 'lp-tok-str' }, { t: ']];' }],
        [],
        [{ t: '        if (' }, { t: 'count', c: 'lp-tok-fn' }, { t: '($buffer) >= ' }, { t: '500', c: 'lp-tok-num' }, { t: ') {' }],
        [{ t: '            DataRecord::' }, { t: 'insert', c: 'lp-tok-fn' }, { t: '($buffer);' }],
        [{ t: '            $buffer = [];' }],
        [{ t: '        }' }],
        [{ t: '    }' }],
        [],
        [{ t: '    $dataset->' }, { t: 'increment', c: 'lp-tok-fn' }, { t: '(' }, { t: "'record_count'", c: 'lp-tok-str' }, { t: ', $inserted);' }],
        [{ t: '});' }],
    ],
    metrics: [
        [{ t: '// app/Jobs/RunPipeline.php', c: 'lp-tok-com' }],
        [],
        [{ t: '$run->' }, { t: 'forceFill', c: 'lp-tok-fn' }, { t: '([' }],
        [{ t: '    ' }, { t: "'status'", c: 'lp-tok-str' }, { t: '        => ' }, { t: "'success'", c: 'lp-tok-str' }, { t: ',' }],
        [{ t: '    ' }, { t: "'rows_processed'", c: 'lp-tok-str' }, { t: ' => $inserted,' }],
        [{ t: '    ' }, { t: "'duration_ms'", c: 'lp-tok-str' }, { t: '    => $elapsed,' }],
        [{ t: '    ' }, { t: "'finished_at'", c: 'lp-tok-str' }, { t: '    => ' }, { t: 'now', c: 'lp-tok-fn' }, { t: '(),' }],
        [{ t: '])->' }, { t: 'save', c: 'lp-tok-fn' }, { t: '();' }],
        [],
        [{ t: '// Metrik dan kesegaran dataset ikut diperbarui.', c: 'lp-tok-com' }],
    ],
};

const activeTab = ref('queue');
const copied = ref(false);
let resetTimer;

const snippet = computed(() => snippets[activeTab.value]);
const activeFile = computed(() => tabs.find((tab) => tab.id === activeTab.value)?.file ?? '');

const sourceUrl = computed(() =>
    encodeURI(`https://github.com/Jojonathan-GG/Syntexis/blob/v0.1(beta)/${activeFile.value}`)
);

function plainText() {
    return snippet.value.map((line) => line.map((segment) => segment.t).join('')).join('\n');
}

async function copySnippet() {
    try {
        await navigator.clipboard.writeText(plainText());
        copied.value = true;
        clearTimeout(resetTimer);
        resetTimer = setTimeout(() => {
            copied.value = false;
        }, 1800);
    } catch {
        copied.value = false;
    }
}

onBeforeUnmount(() => clearTimeout(resetTimer));
</script>

<template>
    <div class="lp-card overflow-hidden">
        <div class="flex items-center justify-between gap-3 border-b border-white/[0.07] bg-white/[0.015] px-4 py-2.5">
            <div class="flex items-center gap-1.5">
                <span class="h-2 w-2 rounded-full bg-rose-400/60" />
                <span class="h-2 w-2 rounded-full bg-amber-300/60" />
                <span class="h-2 w-2 rounded-full bg-emerald-400/60" />
                <span class="ml-2 font-mono text-[8.5px] text-slate-500">syntexis · source</span>
            </div>
            <div class="flex items-center gap-2">
                <a
                    :href="sourceUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 rounded-md border border-white/10 bg-white/[0.03] px-2 py-1 font-mono text-[8px] text-slate-400 transition hover:border-indigo-400/40 hover:text-white"
                >
                    Sumber
                    <Icon name="external" :size="9" />
                </a>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md border border-white/10 bg-white/[0.03] px-2 py-1 font-mono text-[8px] text-slate-400 transition hover:border-indigo-400/40 hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400"
                    @click="copySnippet"
                >
                    <Icon :name="copied ? 'check' : 'file'" :size="9" />
                    {{ copied ? 'Tersalin' : 'Salin' }}
                </button>
            </div>
        </div>

        <div class="flex flex-wrap gap-1 border-b border-white/[0.05] px-3 pt-2" role="tablist" aria-label="Contoh kode arsitektur">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.id"
                class="relative rounded-t-lg px-3 py-2 font-mono text-[9px] transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400"
                :class="activeTab === tab.id ? 'bg-white/[0.04] text-white' : 'text-slate-500 hover:text-slate-300'"
                @click="activeTab = tab.id"
            >
                {{ tab.label }}
                <span v-if="activeTab === tab.id" class="absolute inset-x-1 bottom-0 h-px bg-gradient-to-r from-indigo-400 to-cyan-400" />
            </button>
        </div>

        <div class="lp-code max-h-[22rem] overflow-auto py-3">
            <div v-for="(line, index) in snippet" :key="`${activeTab}-${index}`" class="lp-code-line">
                <span class="lp-code-num">{{ String(index + 1).padStart(2, '0') }}</span>
                <code class="whitespace-pre">
                    <span v-for="(segment, segmentIndex) in line" :key="segmentIndex" :class="segment.c">{{ segment.t }}</span>
                </code>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3 border-t border-white/[0.05] px-4 py-2.5">
            <p class="truncate font-mono text-[8px] text-slate-500">{{ activeFile }}</p>
            <span class="flex items-center gap-1.5 font-mono text-[8px] text-emerald-300">
                <span class="lp-glow-dot !h-1 !w-1" /> tests passing
            </span>
        </div>
    </div>
</template>

<script setup>
import { router } from '@inertiajs/vue3';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import DirectiveCard from './DirectiveCard.vue';

const props = defineProps({
    directives: { type: Object, required: true },
});

function update(directive, status) {
    router.patch(route('directives.update', directive.id), { status }, { preserveScroll: true });
}
</script>

<template>
    <section class="mb-5">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-sm font-bold tracking-[-0.015em] text-foreground">Directives</h2>
            <span class="font-mono text-[11px] tabular-nums text-muted-foreground">{{ directives.active.length }} open</span>
        </div>

        <div v-if="directives.active.length" class="grid gap-3">
            <DirectiveCard
                v-for="directive in directives.active"
                :key="directive.id"
                :directive="directive"
                @status="update(directive, $event)"
            />
        </div>
        <EmptyState
            v-else
            icon="bolt"
            title="No directives yet"
            description="Directives appear once a dataset has enough recognisable columns."
        />

        <details v-if="directives.resolved_count" class="mt-3">
            <summary class="cursor-pointer text-xs text-muted-foreground">{{ directives.resolved_count }} resolved</summary>
            <div class="mt-3 grid gap-3">
                <DirectiveCard v-for="directive in directives.resolved" :key="directive.id" :directive="directive" readonly />
            </div>
        </details>
    </section>
</template>

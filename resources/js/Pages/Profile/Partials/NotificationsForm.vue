<script setup>
import { useForm } from '@inertiajs/vue3';
import { Switch } from '@/Components/Ui/switch';
import { ref } from 'vue';

const props = defineProps({
    initial: {
        type: Object,
        default: () => ({ run_failures: false, weekly_digest: false }),
    },
});

const form = useForm({
    run_failures: props.initial.run_failures,
    weekly_digest: props.initial.weekly_digest,
});

const saving = ref(false);

function save() {
    saving.value = true;

    form.patch(route('profile.notifications'), {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            saving.value = false;
        },
    });
}
</script>

<template>
    <section>
        <header>
            <h2 class="text-sm font-bold tracking-[-0.015em]">Notifications</h2>
            <p class="mt-1 text-xs text-muted-foreground">
                Email only. You can turn these off at any time.
            </p>
        </header>

        <div class="mt-4 space-y-3">
            <div class="flex items-center justify-between gap-4 rounded-md border border-border px-4 py-3">
                <div>
                    <p class="text-sm font-medium">Pipeline run failures</p>
                    <p class="text-[11px] text-muted-foreground">Email me when a run fails.</p>
                </div>
                <Switch :checked="form.run_failures" @update:checked="(value) => { form.run_failures = value; save(); }" />
            </div>

            <div class="flex items-center justify-between gap-4 rounded-md border border-border px-4 py-3">
                <div>
                    <p class="text-sm font-medium">Weekly digest</p>
                    <p class="text-[11px] text-muted-foreground">A Sunday summary of runs, records and alerts.</p>
                </div>
                <Switch :checked="form.weekly_digest" @update:checked="(value) => { form.weekly_digest = value; save(); }" />
            </div>
        </div>

        <p v-if="form.recentlySuccessful" class="mt-2 text-xs text-muted-foreground">Saved.</p>
    </section>
</template>

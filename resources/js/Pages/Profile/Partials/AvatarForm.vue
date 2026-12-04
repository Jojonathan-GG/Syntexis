<script setup>
import { useForm } from '@inertiajs/vue3';
import { Label } from '@/Components/Ui/label';
import { Input } from '@/Components/Ui/input';
import { Button } from '@/Components/Ui/button';

const props = defineProps({
    swatches: { type: Array, default: () => [] },
    current: { type: String, default: '' },
});

const form = useForm({ avatar_color: props.current });

function choose(color) {
    if (color === props.current) {
        return;
    }

    form.avatar_color = color;
    form.patch(route('profile.avatar'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            props.current = color;
        },
    });
}
</script>

<template>
    <section>
        <header>
            <h2 class="text-sm font-bold tracking-[-0.015em]">Avatar colour</h2>
            <p class="mt-1 text-xs text-muted-foreground">
                Shown beside your name across the workspace.
            </p>
        </header>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <button
                v-for="color in swatches"
                :key="color"
                type="button"
                class="relative h-8 w-8 rounded-full ring-offset-2 ring-offset-background transition focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :class="form.avatar_color === color ? 'ring-2 ring-ring' : 'hover:scale-105'"
                :style="{ backgroundColor: color }"
                :aria-label="`Use ${color}`"
                :aria-pressed="form.avatar_color === color"
                @click="choose(color)"
            />
        </div>

        <p v-if="form.errors.avatar_color" class="mt-2 text-xs text-destructive">{{ form.errors.avatar_color }}</p>
    </section>
</template>

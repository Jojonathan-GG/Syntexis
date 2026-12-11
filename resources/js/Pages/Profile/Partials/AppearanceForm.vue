<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Card } from '@/Components/Ui/card';
import Icon from '@/Components/Ui/Icon.vue';
import { applyTheme } from '@/lib/theme';

const props = defineProps({
    current: { type: String, default: 'system' },
});

const form = useForm({ theme: props.current });

const options = [
    { value: 'light', label: 'Light', hint: 'Warm paper', icon: 'sun' },
    { value: 'dark', label: 'Dark', hint: 'Ink canvas', icon: 'moon' },
    { value: 'system', label: 'System', hint: 'Follow device', icon: 'settings' },
];

watch(
    () => props.current,
    (value) => {
        if (value && value !== form.theme) {
            form.theme = value;
        }
    },
);

function choose(theme) {
    if (theme === form.theme) {
        return;
    }

    form.theme = theme;
    applyTheme(theme);

    form.patch(route('profile.appearance'), {
        preserveScroll: true,
        preserveState: true,
    });
}
</script>

<template>
    <section>
        <header>
            <h2 class="text-sm font-bold tracking-[-0.015em]">Appearance</h2>
            <p class="mt-1 text-xs text-muted-foreground">
                Applies immediately and is saved to your account.
            </p>
        </header>

        <div class="mt-4 grid grid-cols-3 gap-3">
            <Card
                v-for="option in options"
                :key="option.value"
                class="cursor-pointer p-4 transition"
                :class="form.theme === option.value ? 'border-accent/50 ring-1 ring-accent/30' : 'hover:border-border'"
                @click="choose(option.value)"
            >
                <div class="flex items-center gap-2">
                    <Icon :name="option.icon" :size="16" :class="form.theme === option.value ? 'text-accent' : 'text-muted-foreground'" />
                    <span class="text-sm font-semibold">{{ option.label }}</span>
                    <Icon v-if="form.theme === option.value" name="check" :size="14" class="ml-auto text-accent" />
                </div>
                <p class="mt-1 text-[11px] text-muted-foreground">{{ option.hint }}</p>
            </Card>
        </div>
    </section>
</template>

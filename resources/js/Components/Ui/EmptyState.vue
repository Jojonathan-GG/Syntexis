<script setup>
import Icon from './Icon.vue';

defineProps({
    icon: { type: String, default: 'layers' },
    title: { type: String, required: true },
    description: { type: String, default: '' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-md bg-muted text-muted-foreground">
            <Icon :name="icon" :size="22" />
        </div>
        <h3 class="text-sm font-semibold text-foreground">{{ title }}</h3>
        <p v-if="description" class="mt-1 max-w-sm text-sm text-muted-foreground">
            {{ description }}
        </p>
        <div class="mt-5"><slot /></div>
    </div>
</template>
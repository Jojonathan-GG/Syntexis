<script setup>
import { computed, onUnmounted, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Label } from '@/Components/Ui/label';
import { Button } from '@/Components/Ui/button';
import { Avatar, AvatarFallback, AvatarImage } from '@/Components/Ui/avatar';
import Icon from '@/Components/Ui/Icon.vue';

const props = defineProps({
    swatches: { type: Array, default: () => [] },
    current: { type: String, default: '' },
    avatarUrl: { type: String, default: null },
    name: { type: String, default: '' },
});

const colorForm = useForm({ avatar_color: props.current });
const uploadForm = useForm({ avatar: null });
const fileInput = ref(null);
const previewUrl = ref(null);

const initials = computed(() => props.name?.slice(0, 1).toUpperCase() || 'U');
const displayColor = computed(() => colorForm.avatar_color || props.current || '#D6462F');
const shownUrl = computed(() => previewUrl.value || props.avatarUrl || null);

function choose(color) {
    if (color === props.current) {
        return;
    }

    colorForm.avatar_color = color;
    colorForm.patch(route('profile.avatar'), {
        preserveScroll: true,
        preserveState: true,
    });
}

function pickFile(event) {
    const file = event.target.files?.[0] ?? null;

    if (!file) {
        return;
    }

    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }

    uploadForm.avatar = file;
    previewUrl.value = URL.createObjectURL(file);
}

function upload() {
    uploadForm.post(route('profile.avatar.store'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            uploadForm.reset();
            clearPreview();

            if (fileInput.value) {
                fileInput.value.value = '';
            }
        },
    });
}

function remove() {
    router.delete(route('profile.avatar.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.reset();
            clearPreview();
        },
    });
}

function clearPreview() {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
        previewUrl.value = null;
    }
}

onUnmounted(clearPreview);
</script>

<template>
    <section>
        <header>
            <h2 class="text-sm font-bold tracking-[-0.015em]">Avatar</h2>
            <p class="mt-1 text-xs text-muted-foreground">
                Upload a photo or pick a fallback colour shown beside your name.
            </p>
        </header>

        <div class="mt-4 flex items-start gap-5">
            <Avatar class="h-20 w-20">
                <AvatarImage v-if="shownUrl" :src="shownUrl" :alt="name" />
                <AvatarFallback :style="{ background: displayColor }" class="text-2xl font-bold text-white">
                    {{ initials }}
                </AvatarFallback>
            </Avatar>

            <div class="space-y-3">
                <Label for="avatar">Profile photo</Label>
                <input
                    id="avatar"
                    ref="fileInput"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="block max-w-full text-xs file:mr-3 file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-2 file:text-xs file:font-medium file:text-primary-foreground"
                    @change="pickFile"
                />

                <p v-if="uploadForm.errors.avatar" class="text-xs text-destructive">{{ uploadForm.errors.avatar }}</p>

                <div class="flex flex-wrap gap-2">
                    <Button v-if="uploadForm.avatar" type="button" size="sm" :disabled="uploadForm.processing" @click="upload">
                        <Icon name="arrow-up" :size="14" />
                        {{ uploadForm.processing ? 'Uploading…' : 'Upload photo' }}
                    </Button>
                    <Button v-if="avatarUrl" type="button" size="sm" variant="outline" @click="remove">
                        <Icon name="trash" :size="14" /> Remove photo
                    </Button>
                </div>
            </div>
        </div>

        <div class="mt-6 border-t border-border pt-4">
            <h3 class="text-xs font-semibold text-muted-foreground">Fallback colour</h3>
            <p class="mt-1 text-[11px] text-muted-foreground">Used when no photo is uploaded.</p>

            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button
                    v-for="color in swatches"
                    :key="color"
                    type="button"
                    class="relative h-8 w-8 rounded-full ring-offset-2 ring-offset-background transition focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="colorForm.avatar_color === color ? 'ring-2 ring-ring' : 'hover:scale-105'"
                    :style="{ backgroundColor: color }"
                    :aria-label="`Use ${color}`"
                    :aria-pressed="colorForm.avatar_color === color"
                    @click="choose(color)"
                />
            </div>

            <p v-if="colorForm.errors.avatar_color" class="mt-2 text-xs text-destructive">{{ colorForm.errors.avatar_color }}</p>
        </div>
    </section>
</template>

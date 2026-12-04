<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Label } from '@/Components/Ui/label';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout>
        <Head title="Forgot Password" />

        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#e9694f]">Account recovery</p>
        <h1 class="mt-1.5 text-2xl font-extrabold tracking-[-0.03em]">Forgot your password?</h1>
        <p class="mt-1.5 text-sm text-[#f2f1ee]/60">
            No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.
        </p>

        <div v-if="status" class="mt-4 rounded-md border border-[#3ecf8e]/30 bg-[#3ecf8e]/10 px-3 py-2 text-sm text-[#3ecf8e]">
            {{ status }}
        </div>

        <form class="mt-7 space-y-4" @submit.prevent="submit">
            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="email">Email</Label>
                <input id="email" v-model="form.email" type="email" class="uv-input" required autofocus autocomplete="username" />
                <p v-if="form.errors.email" class="mt-1 text-xs text-[#e05252]">{{ form.errors.email }}</p>
            </div>

            <button type="submit" class="uv-button" :disabled="form.processing">
                {{ form.processing ? 'Sending...' : 'Email password reset link' }}
            </button>
        </form>
    </GuestLayout>
</template>

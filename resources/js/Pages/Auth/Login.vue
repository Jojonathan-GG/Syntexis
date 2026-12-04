<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';
import { Label } from '@/Components/Ui/label';
import { Checkbox } from '@/Components/Ui/checkbox';

defineProps({
    canResetPassword: { type: Boolean, default: false },
    status: { type: String, default: '' },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit() {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <GuestLayout>
        <Head title="Log in" />

        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#e9694f]">Welcome back</p>
        <h1 class="mt-1.5 text-2xl font-extrabold tracking-[-0.03em]">Sign in to Syntexis</h1>
        <p class="mt-1.5 text-sm text-[#f2f1ee]/60">Use your workspace account to continue.</p>

        <div v-if="status" class="mt-4 rounded-md border border-[#3ecf8e]/30 bg-[#3ecf8e]/10 px-3 py-2 text-sm text-[#3ecf8e]">
            {{ status }}
        </div>

        <form class="mt-7 space-y-4" @submit.prevent="submit">
            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="email">Work email</Label>
                <input id="email" v-model="form.email" type="email" class="uv-input" required autofocus autocomplete="username" />
                <p v-if="form.errors.email" class="mt-1 text-xs text-[#e05252]">{{ form.errors.email }}</p>
            </div>

            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="password">Password</Label>
                <input id="password" v-model="form.password" type="password" class="uv-input" required autocomplete="current-password" />
                <p v-if="form.errors.password" class="mt-1 text-xs text-[#e05252]">{{ form.errors.password }}</p>
            </div>

            <div class="flex items-center justify-between">
                <label class="flex items-center gap-2 text-sm text-[#f2f1ee]/70">
                    <Checkbox v-model:checked="form.remember" name="remember" />
                    Remember me
                </label>
                <Link v-if="canResetPassword" :href="route('password.request')" class="text-sm font-semibold text-[#e9694f] hover:text-[#f2f1ee]">
                    Forgot password?
                </Link>
            </div>

            <button type="submit" class="uv-button" :disabled="form.processing">
                <Icon name="logout" :size="16" class="rotate-180" />
                {{ form.processing ? 'Signing in...' : 'Sign in' }}
            </button>
        </form>

        <p class="mt-6 text-center text-xs text-[#f2f1ee]/60">
            New to Syntexis?
            <Link :href="route('register')" class="font-semibold text-[#e9694f] hover:text-[#f2f1ee]">Create an account</Link>
        </p>
    </GuestLayout>
</template>

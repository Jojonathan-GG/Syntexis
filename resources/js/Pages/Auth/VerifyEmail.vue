<script setup>
import { computed } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout>
        <Head title="Email Verification" />

        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#e9694f]">Almost there</p>
        <h1 class="mt-1.5 text-2xl font-extrabold tracking-[-0.03em]">Verify your email</h1>
        <p class="mt-1.5 text-sm text-[#f2f1ee]/60">
            Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn't receive the email, we will gladly send you another.
        </p>

        <div
            v-if="verificationLinkSent"
            class="mt-4 rounded-md border border-[#3ecf8e]/30 bg-[#3ecf8e]/10 px-3 py-2 text-sm text-[#3ecf8e]"
        >
            A new verification link has been sent to the email address you provided during registration.
        </div>

        <div class="mt-7 flex items-center justify-between gap-3">
            <button type="button" class="uv-button w-auto" :disabled="form.processing" @click="submit">
                {{ form.processing ? 'Sending...' : 'Resend verification email' }}
            </button>

            <Link
                :href="route('logout')"
                method="post"
                as="button"
                class="text-sm font-semibold text-[#f2f1ee]/60 underline hover:text-[#f2f1ee]"
                >Log out</Link
            >
        </div>
    </GuestLayout>
</template>

<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import BrandLogo from '@/Components/Ui/BrandLogo.vue';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';

/**
 * Step two of registration: the emailed code. Reached straight from the
 * register form; if the pending registration expired, the visitor is sent
 * back with a message and can start over from the register form.
 */
const props = defineProps({
    email: { type: String, default: '' },
});

const currentYear = new Date().getFullYear();

const form = useForm({
    email: props.email,
    code: '',
});

const resendForm = useForm({
    email: props.email,
});

const resendIn = ref(0);
let countdownTimer = null;

function startResendCountdown() {
    resendIn.value = 60;

    clearInterval(countdownTimer);
    countdownTimer = setInterval(() => {
        resendIn.value = Math.max(0, resendIn.value - 1);

        if (resendIn.value === 0) {
            clearInterval(countdownTimer);
        }
    }, 1000);
}

function resend() {
    resendForm.post(route('register.resend'), {
        onSuccess: () => {
            form.reset('code');
            startResendCountdown();
        },
    });
}

function submit() {
    form.post(route('register.verify.attempt'));
}

onBeforeUnmount(() => clearInterval(countdownTimer));
</script>

<template>
    <Head title="Confirm your email" />

    <div class="flex min-h-screen bg-background text-foreground">
        <!-- Form column -->
        <div class="relative flex flex-1 flex-col px-5 py-8 sm:px-8">
            <div class="flex items-center gap-2.5">
                <BrandLogo class="size-8 rounded-[5px]" />
                <p class="text-lg font-extrabold tracking-tight">Syntexis</p>
            </div>

            <div class="flex flex-1 items-center justify-center">
                <div class="w-full max-w-[26rem] py-12">
                    <p class="font-mono text-[10.5px] font-medium uppercase tracking-[0.18em] text-muted-foreground">
                        One last check
                    </p>
                    <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.04em]">Confirm your email</h1>
                    <p class="mt-2 text-[15px] leading-relaxed text-muted-foreground">
                        We sent a 6-digit code to
                        <span class="font-semibold text-foreground">{{ email }}</span>.
                        It expires in 10 minutes.
                    </p>

                    <form class="mt-8 space-y-4" @submit.prevent="submit">
                        <div class="space-y-2">
                            <Label for="code">Verification code</Label>
                            <Input
                                id="code"
                                v-model="form.code"
                                type="text"
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                maxlength="6"
                                placeholder="000000"
                                class="text-center font-mono text-lg tracking-[0.4em]"
                                required
                                autofocus
                            />
                            <p v-if="form.errors.code" class="text-xs text-destructive">{{ form.errors.code }}</p>
                            <p v-if="form.errors.email" class="text-xs text-destructive">{{ form.errors.email }}</p>
                        </div>

                        <Button type="submit" class="w-full" size="lg" :disabled="form.processing">
                            {{ form.processing ? 'Verifying...' : 'Verify and create account' }}
                        </Button>

                        <div class="flex items-center justify-between text-xs text-muted-foreground">
                            <Link :href="route('register')" class="font-semibold hover:text-foreground">
                                Use a different email
                            </Link>
                            <button
                                type="button"
                                class="font-semibold text-accent hover:underline disabled:cursor-not-allowed disabled:opacity-50 disabled:no-underline"
                                :disabled="resendIn > 0 || resendForm.processing"
                                @click="resend"
                            >
                                {{ resendIn > 0 ? `Resend code in ${resendIn}s` : (resendForm.processing ? 'Sending...' : 'Resend code') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <p class="text-xs text-muted-foreground">© {{ currentYear }} Syntexis.</p>
        </div>

        <!-- Brand panel: same inverted surface as the auth panel -->
        <aside class="relative hidden w-2/3 flex-col justify-between overflow-hidden p-12 lg:flex register-panel">
            <div class="register-glow" aria-hidden="true" />

            <div class="relative flex items-center gap-3">
                <BrandLogo class="size-10 rounded-xl" />
                <div>
                    <p class="text-lg font-extrabold tracking-tight">Syntexis</p>
                    <p class="font-mono text-[10px] font-medium uppercase tracking-[0.18em] text-accent">
                        Unified EAI
                    </p>
                </div>
            </div>

            <div class="relative max-w-md">
                <div class="register-rule mb-5" aria-hidden="true" />
                <h2 class="whitespace-pre-line text-4xl font-extrabold leading-[1.1] tracking-[-0.03em]">
                    Almost there.
                    {{ ' ' }}
                    One code away.
                </h2>
                <p class="mt-5 text-sm leading-relaxed register-muted">
                    Accounts are only created once an email address is proven — every workspace on
                    Syntexis belongs to a real, reachable human. No unverified stragglers in the database.
                </p>
            </div>

            <p class="relative text-xs register-muted">
                © {{ currentYear }} Syntexis. Enterprise integration intelligence.
            </p>
        </aside>
    </div>
</template>

<style scoped>
.register-panel {
    background: var(--foreground);
    color: var(--background);
}

.register-glow {
    position: absolute;
    top: 18%;
    right: -10%;
    width: 24rem;
    aspect-ratio: 1;
    border-radius: 50%;
    background: radial-gradient(circle, color-mix(in srgb, var(--accent) 22%, transparent), transparent 65%);
    filter: blur(20px);
    pointer-events: none;
}

.register-rule {
    border-color: color-mix(in oklab, var(--background) 16%, transparent);
}

.register-rule.mb-5 {
    height: 1px;
    background: color-mix(in oklab, var(--background) 16%, transparent);
    border: 0;
}

.register-muted {
    color: color-mix(in oklab, var(--background) 58%, transparent);
}
</style>

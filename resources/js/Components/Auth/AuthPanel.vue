<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import BrandLogo from '@/Components/Ui/BrandLogo.vue';
import { Button } from '@/Components/Ui/button';
import { Checkbox } from '@/Components/Ui/checkbox';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';

/**
 * The shared auth experience: sign in and register in one panel, switched
 * client-side with a slide animation. Both Breeze routes render this
 * component; the mode comes from the route, toggling updates the URL with
 * replaceState so links stay shareable without a server round-trip.
 */
const props = defineProps({
    initialMode: { type: String, default: 'login' },
    canResetPassword: { type: Boolean, default: false },
    status: { type: String, default: '' },
});

const mode = ref(props.initialMode === 'register' ? 'register' : 'login');

const titles = {
    login: { eyebrow: 'Welcome back', heading: 'Sign in to Syntexis', sub: 'Use your workspace account to continue.' },
    register: { eyebrow: 'Get started', heading: 'Create your workspace', sub: 'One workspace for every system you run.' },
};

const panelCopy = {
    login: {
        headline: 'Welcome back.\nYour data waited for you.',
        lede: 'Pick up where you left off — pipelines, directives, and insights are as you left them.',
    },
    register: {
        headline: 'Fuse every system.\nSurface every insight.',
        lede: 'Connect your ERP, CRM, databases and SaaS tools. Normalize complex data into a canonical model and turn it into decisions — from one workspace.',
    },
};

const currentTitle = computed(() => titles[mode.value]);

const loginForm = useForm({
    email: '',
    password: '',
    remember: false,
});

const registerForm = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

function submitLogin() {
    loginForm.post(route('login'), {
        onFinish: () => loginForm.reset('password'),
    });
}

function submitRegister() {
    registerForm.post(route('register'), {
        onFinish: () => registerForm.reset('password', 'password_confirmation'),
    });
}

function switchTo(next) {
    if (mode.value === next) {
        return;
    }

    mode.value = next;

    // Keep the address bar honest without a server round-trip.
    window.history?.replaceState(window.history.state, '', next === 'login' ? route('login') : route('register'));
}

const currentYear = new Date().getFullYear();
</script>

<template>
    <Head :title="mode === 'login' ? 'Log in' : 'Register'" />

    <div class="flex min-h-screen bg-background text-foreground">
        <!-- Form column -->
        <div class="relative flex flex-1 flex-col px-5 py-8 sm:px-8">
            <div class="flex items-center gap-2.5">
                <BrandLogo class="size-8 rounded-[5px]" />
                <p class="text-lg font-extrabold tracking-tight">Syntexis</p>
            </div>

            <div class="flex flex-1 items-center justify-center">
                <div class="w-full max-w-[26rem] py-12">
                    <Transition name="auth-form" mode="out-in">
                        <div :key="mode">
                            <p class="font-mono text-[10.5px] font-medium uppercase tracking-[0.18em] text-muted-foreground">
                                {{ currentTitle.eyebrow }}
                            </p>
                            <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.04em]">{{ currentTitle.heading }}</h1>
                            <p class="mt-2 text-[15px] leading-relaxed text-muted-foreground">{{ currentTitle.sub }}</p>
                        </div>
                    </Transition>

                    <!-- Mode switch -->
                    <div class="relative mt-7 grid grid-cols-2 rounded-lg border border-border bg-muted/60 p-1" role="tablist" aria-label="Sign in or create an account">
                        <span
                            class="pointer-events-none absolute inset-y-1 w-[calc(50%-0.25rem)] rounded-md bg-card shadow-sm transition-transform duration-200 ease-out"
                            :class="mode === 'login' ? 'translate-x-0' : 'translate-x-[calc(100%+0.5rem)]'"
                            aria-hidden="true"
                        />
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="mode === 'login'"
                            class="relative z-10 rounded-md py-1.5 text-[13px] font-semibold transition-colors"
                            :class="mode === 'login' ? 'text-foreground' : 'text-muted-foreground hover:text-foreground'"
                            @click="switchTo('login')"
                        >
                            Sign in
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="mode === 'register'"
                            class="relative z-10 rounded-md py-1.5 text-[13px] font-semibold transition-colors"
                            :class="mode === 'register' ? 'text-foreground' : 'text-muted-foreground hover:text-foreground'"
                            @click="switchTo('register')"
                        >
                            Create account
                        </button>
                    </div>

                    <div v-if="status" class="mt-4 rounded-md border border-success/30 bg-success/10 px-3 py-2 text-sm text-success">
                        {{ status }}
                    </div>

                    <Transition name="auth-form" mode="out-in">
                        <!-- Sign in -->
                        <form v-if="mode === 'login'" key="login" class="mt-6 space-y-4" @submit.prevent="submitLogin">
                            <div class="space-y-2">
                                <Label for="email">Work email</Label>
                                <Input id="email" v-model="loginForm.email" type="email" required autofocus autocomplete="username" />
                                <p v-if="loginForm.errors.email" class="text-xs text-destructive">{{ loginForm.errors.email }}</p>
                            </div>

                            <div class="space-y-2">
                                <Label for="password">Password</Label>
                                <Input id="password" v-model="loginForm.password" type="password" required autocomplete="current-password" />
                                <p v-if="loginForm.errors.password" class="text-xs text-destructive">{{ loginForm.errors.password }}</p>
                            </div>

                            <div class="flex items-center justify-between">
                                <label class="flex items-center gap-2 text-sm text-muted-foreground">
                                    <Checkbox v-model:checked="loginForm.remember" name="remember" />
                                    Remember me
                                </label>
                                <Link v-if="canResetPassword" :href="route('password.request')" class="text-sm font-semibold text-accent hover:underline">
                                    Forgot password?
                                </Link>
                            </div>

                            <Button type="submit" class="w-full" size="lg" :disabled="loginForm.processing">
                                {{ loginForm.processing ? 'Signing in...' : 'Sign in' }}
                            </Button>
                        </form>

                        <!-- Register -->
                        <form v-else key="register" class="mt-6 space-y-4" @submit.prevent="submitRegister">
                            <div class="space-y-2">
                                <Label for="name">Name</Label>
                                <Input id="name" v-model="registerForm.name" type="text" required autofocus autocomplete="name" />
                                <p v-if="registerForm.errors.name" class="text-xs text-destructive">{{ registerForm.errors.name }}</p>
                            </div>

                            <div class="space-y-2">
                                <Label for="register-email">Work email</Label>
                                <Input id="register-email" v-model="registerForm.email" type="email" required autocomplete="username" />
                                <p v-if="registerForm.errors.email" class="text-xs text-destructive">{{ registerForm.errors.email }}</p>
                            </div>

                            <div class="space-y-2">
                                <Label for="register-password">Password</Label>
                                <Input
                                    id="register-password"
                                    v-model="registerForm.password"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                />
                                <p v-if="registerForm.errors.password" class="text-xs text-destructive">
                                    {{ registerForm.errors.password }}
                                </p>
                            </div>

                            <div class="space-y-2">
                                <Label for="register-password_confirmation">Confirm password</Label>
                                <Input
                                    id="register-password_confirmation"
                                    v-model="registerForm.password_confirmation"
                                    type="password"
                                    required
                                    autocomplete="new-password"
                                />
                                <p v-if="registerForm.errors.password_confirmation" class="text-xs text-destructive">
                                    {{ registerForm.errors.password_confirmation }}
                                </p>
                            </div>

                            <Button type="submit" class="w-full" size="lg" :disabled="registerForm.processing">
                                {{ registerForm.processing ? 'Creating account...' : 'Create account' }}
                            </Button>
                        </form>
                    </Transition>
                </div>
            </div>

            <p class="text-xs text-muted-foreground">© {{ currentYear }} Syntexis.</p>
        </div>

        <!-- Mode-reactive brand panel: the landing hero's inverted surface -->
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

                <Transition name="auth-panel" mode="out-in">
                    <div :key="mode">
                        <h2 class="whitespace-pre-line text-4xl font-extrabold leading-[1.1] tracking-[-0.03em]">
                            {{ panelCopy[mode].headline }}
                        </h2>
                        <p class="mt-5 text-sm leading-relaxed register-muted">{{ panelCopy[mode].lede }}</p>
                    </div>
                </Transition>

                <dl class="mt-10 grid grid-cols-3 gap-6 border-t register-rule pt-7">
                    <div>
                        <dd class="font-mono text-3xl font-bold tracking-tight">8+</dd>
                        <dt class="mt-1 text-[11px] register-muted">Connectors</dt>
                    </div>
                    <div>
                        <dd class="font-mono text-3xl font-bold tracking-tight">50k</dd>
                        <dt class="mt-1 text-[11px] register-muted">Rows / run</dt>
                    </div>
                    <div>
                        <dd class="font-mono text-3xl font-bold tracking-tight">RBAC</dd>
                        <dt class="mt-1 text-[11px] register-muted">By design</dt>
                    </div>
                </dl>
            </div>

            <p class="relative text-xs register-muted">
                © {{ currentYear }} Syntexis. Enterprise integration intelligence.
            </p>
        </aside>
    </div>
</template>

<style scoped>
/*
 * The side panel mirrors the landing hero's inverted surface: ink paper,
 * background-coloured ink, one accent rule — all from theme tokens so it
 * follows light and dark with the rest of the app.
 */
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

/* Form + panel copy cross-slide. */
.auth-form-enter-active,
.auth-form-leave-active,
.auth-panel-enter-active,
.auth-panel-leave-active {
    transition:
        opacity 180ms ease,
        transform 180ms ease;
}

.auth-form-enter-from {
    opacity: 0;
    transform: translateX(1.5rem);
}

.auth-form-leave-to {
    opacity: 0;
    transform: translateX(-1.5rem);
}

.auth-panel-enter-from {
    opacity: 0;
    transform: translateY(0.5rem);
}

.auth-panel-leave-to {
    opacity: 0;
    transform: translateY(-0.5rem);
}

@media (prefers-reduced-motion: reduce) {
    .auth-form-enter-active,
    .auth-form-leave-active,
    .auth-panel-enter-active,
    .auth-panel-leave-active,
    .transition-transform {
        transition: none;
    }
}
</style>

<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';

const wordmark = 'Syntexis';

const navLinks = [
    { label: 'Stack', href: '#stack' },
    { label: 'How it works', href: '#how' },
    { label: 'Pricing', href: '#pricing' },
];

const footerLinks = [
    { label: 'Stack', href: '#stack' },
    { label: 'How it works', href: '#how' },
    { label: 'Pricing', href: '#pricing' },
];
</script>

<template>
    <div class="flex min-h-screen flex-col bg-background text-foreground antialiased">
        <header class="site-header sticky top-0 z-40 border-b">
            <div class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-6 px-5 sm:px-8">
                <Link
                    href="/"
                    class="flex items-center gap-2.5 rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-[#101013] focus-visible:outline-none"
                >
                    <span class="grid size-7 place-items-center rounded-[5px] bg-accent text-accent-foreground">
                        <Icon name="workflow" :size="16" :stroke="2.2" />
                    </span>
                    <span class="text-[15px] font-extrabold tracking-[-0.02em]">{{ wordmark }}</span>
                </Link>

                <nav class="hidden items-center gap-7 md:flex" aria-label="Primary">
                    <a
                        v-for="link in navLinks"
                        :key="link.href"
                        :href="link.href"
                        class="site-nav-link rounded-sm text-[13.5px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-[#101013] focus-visible:outline-none"
                    >
                        {{ link.label }}
                    </a>
                </nav>

                <div class="flex items-center gap-2.5">
                    <a
                        :href="route('login')"
                        class="site-signin hidden rounded-sm text-[13.5px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-[#101013] focus-visible:outline-none sm:inline-block"
                    >
                        Sign in
                    </a>
                    <a
                        :href="route('register')"
                        class="site-cta inline-flex h-9 items-center justify-center rounded-md px-4 text-[13.5px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-[#101013] focus-visible:outline-none"
                    >
                        Start free
                    </a>
                </div>
            </div>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-border">
            <div
                class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-5 py-10 sm:px-8 md:flex-row md:items-center md:justify-between"
            >
                <div class="flex items-center gap-2.5">
                    <span class="grid size-6 place-items-center rounded-[4px] bg-accent text-accent-foreground">
                        <Icon name="workflow" :size="13" :stroke="2.4" />
                    </span>
                    <span class="text-[13.5px] font-bold tracking-[-0.01em]">{{ wordmark }}</span>
                </div>

                <nav class="flex flex-wrap items-center gap-x-6 gap-y-2" aria-label="Footer">
                    <a
                        v-for="link in footerLinks"
                        :key="link.href"
                        :href="link.href"
                        class="text-[13px] text-muted-foreground transition-colors hover:text-foreground"
                    >
                        {{ link.label }}
                    </a>
                    <a :href="route('login')" class="text-[13px] text-muted-foreground transition-colors hover:text-foreground">
                        Sign in
                    </a>
                    <Link :href="route('legal.terms')" class="text-[13px] text-muted-foreground transition-colors hover:text-foreground">
                        Terms
                    </Link>
                    <Link :href="route('legal.privacy')" class="text-[13px] text-muted-foreground transition-colors hover:text-foreground">
                        Privacy
                    </Link>
                </nav>

                <p class="text-[12px] text-muted-foreground">&copy; {{ new Date().getFullYear() }} {{ wordmark }}</p>
            </div>
        </footer>
    </div>
</template>

<style scoped>
/*
 * The header is the page's fixed ink frame. It stays black in both themes so
 * the brand bar never washes out above the light hero; its ink is set here,
 * not through the theme tokens, for the same reason.
 */
.site-header {
    background: #101013;
    border-color: rgba(255, 255, 255, 0.1);
    color: #f2f1ee;
}

.site-nav-link {
    color: rgba(242, 241, 238, 0.66);
}

.site-nav-link:hover {
    color: #f2f1ee;
}

.site-signin {
    color: #f2f1ee;
}

.site-signin:hover {
    color: var(--accent);
}

.site-cta {
    background: #f2f1ee;
    color: #14161a;
}

.site-cta:hover {
    background: #ffffff;
}
</style>

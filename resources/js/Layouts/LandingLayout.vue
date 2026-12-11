<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import BrandLogo from '@/Components/Ui/BrandLogo.vue';
import Icon from '@/Components/Ui/Icon.vue';

const wordmark = 'Syntexis';

/** Header destinations. Every one is a real page, not an anchor. */
const navLinks = [
    { label: 'Features', routeName: 'features.index' },
    { label: 'Integrations', routeName: 'integrations.index' },
    { label: 'Security', routeName: 'security.index' },
    { label: 'Pricing', routeName: 'pricing.index' },
    { label: 'About', routeName: 'about.index' },
];

/**
 * Footer groups. `routeName` and `href` are mutually exclusive: an anchor has to
 * carry the landing URL, because `#how` alone resolves against whatever page the
 * visitor happens to be on.
 */
const footerGroups = [
    {
        title: 'Product',
        links: [
            { label: 'Features', routeName: 'features.index' },
            { label: 'Integrations', routeName: 'integrations.index' },
            { label: 'Security', routeName: 'security.index' },
            { label: 'Pricing', routeName: 'pricing.index' },
            { label: 'Changelog', routeName: 'changelog.index' },
            { label: 'Stack', href: route('landing.index') + '#stack' },
            { label: 'How it works', href: route('landing.index') + '#how' },
        ],
    },
    {
        title: 'Company',
        links: [
            { label: 'About', routeName: 'about.index' },
            { label: 'Contact', routeName: 'contact.show' },
        ],
    },
    {
        title: 'Legal',
        links: [
            { label: 'Terms', routeName: 'legal.terms' },
            { label: 'Privacy', routeName: 'legal.privacy' },
        ],
    },
];

const menuOpen = ref(false);

const hrefFor = (link) => (link.routeName ? route(link.routeName) : link.href);

const closeMenu = () => {
    menuOpen.value = false;
};

/**
 * Escape closes the panel wherever the focus sits inside the header.
 *
 * @param {KeyboardEvent} event
 */
const handleKeydown = (event) => {
    if (event.key === 'Escape') {
        closeMenu();
    }
};

onMounted(() => window.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown));
</script>

<template>
    <div class="flex min-h-screen flex-col bg-background text-foreground antialiased">
        <header class="sticky top-0 z-40 border-b border-border/70 bg-background/85 backdrop-blur-md">
            <div class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-6 px-5 sm:px-8">
                <Link
                    href="/"
                    class="flex items-center gap-2.5 rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                >
                    <BrandLogo class="size-7 rounded-[5px]" />
                    <span class="text-[15px] font-extrabold tracking-[-0.02em]">{{ wordmark }}</span>
                </Link>

                <nav class="hidden items-center gap-7 md:flex" aria-label="Primary">
                    <a
                        v-for="link in navLinks"
                        :key="link.routeName"
                        :href="route(link.routeName)"
                        class="rounded-sm text-[13.5px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        {{ link.label }}
                    </a>
                </nav>

                <div class="flex items-center gap-2.5">
                    <a
                        :href="route('login')"
                        class="hidden rounded-sm text-[13.5px] font-semibold text-foreground transition-colors hover:text-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none sm:inline-block"
                    >
                        Sign in
                    </a>
                    <a
                        :href="route('register')"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-primary px-4 text-[13.5px] font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Start free
                    </a>

                    <button
                        type="button"
                        data-nav-toggle
                        class="-mr-1 inline-flex size-9 items-center justify-center rounded-md text-foreground transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none md:hidden"
                        :aria-expanded="menuOpen"
                        aria-controls="marketing-nav-panel"
                        :aria-label="menuOpen ? 'Close menu' : 'Menu'"
                        @click="menuOpen = !menuOpen"
                    >
                        <Icon :name="menuOpen ? 'x' : 'menu'" :size="18" />
                    </button>
                </div>
            </div>

            <div
                v-if="menuOpen"
                id="marketing-nav-panel"
                data-nav-panel
                class="border-t border-border bg-background md:hidden"
            >
                <nav class="mx-auto w-full max-w-6xl px-5 py-3 sm:px-8" aria-label="Primary, mobile">
                    <a
                        v-for="link in navLinks"
                        :key="link.routeName"
                        :href="route(link.routeName)"
                        class="block rounded-sm py-2.5 text-[14px] font-medium text-foreground transition-colors hover:text-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="closeMenu"
                    >
                        {{ link.label }}
                    </a>
                    <a
                        :href="route('login')"
                        class="block rounded-sm border-t border-border py-2.5 text-[14px] font-semibold text-foreground transition-colors hover:text-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="closeMenu"
                    >
                        Sign in
                    </a>
                </nav>
            </div>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-12 sm:px-8">
                <div class="flex flex-col gap-3 border-b border-border pb-6 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-2.5">
                        <BrandLogo class="size-6 rounded-[4px]" />
                        <span class="text-[13.5px] font-bold tracking-[-0.01em]">{{ wordmark }}</span>
                    </div>

                    <div class="flex items-center gap-5">
                        <a
                            :href="route('login')"
                            class="text-[13px] text-muted-foreground transition-colors hover:text-foreground"
                        >
                            Sign in
                        </a>
                        <p class="text-[12px] text-muted-foreground">
                            &copy; {{ new Date().getFullYear() }} {{ wordmark }}
                        </p>
                    </div>
                </div>

                <div class="mt-8 grid grid-cols-2 gap-8 sm:grid-cols-3">
                    <div v-for="group in footerGroups" :key="group.title">
                        <h2 class="text-[11.5px] font-semibold text-foreground">{{ group.title }}</h2>
                        <ul class="mt-3 space-y-2">
                            <li v-for="link in group.links" :key="link.label">
                                <a
                                    :href="hrefFor(link)"
                                    class="text-[13px] text-muted-foreground transition-colors hover:text-foreground"
                                >
                                    {{ link.label }}
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </footer>
    </div>
</template>

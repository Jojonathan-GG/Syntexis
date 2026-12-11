<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';
import BrandMark from './BrandMark.vue';

defineProps({
    isAuthenticated: { type: Boolean, default: false },
});

const navItems = [
    { id: 'platform', label: 'Platform' },
    { id: 'workflow', label: 'Alur kerja' },
    { id: 'insights', label: 'Observability' },
    { id: 'connectors', label: 'Konektor' },
    { id: 'faq', label: 'FAQ' },
];

const scrolled = ref(false);
const mobileOpen = ref(false);
const activeId = ref('');
let sectionObserver;

function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function onScroll() {
    scrolled.value = window.scrollY > 14;
}

function closeMobile() {
    mobileOpen.value = false;
    document.body.style.overflow = '';
}

function toggleMobile() {
    mobileOpen.value = !mobileOpen.value;
    document.body.style.overflow = mobileOpen.value ? 'hidden' : '';
}

function goTo(id) {
    const target = document.getElementById(id);

    if (!target) {
        return;
    }

    closeMobile();
    target.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'start' });
    window.history.replaceState(null, '', `#${id}`);
    activeId.value = id;
}

function goTop() {
    closeMobile();
    window.scrollTo({ top: 0, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
    window.history.replaceState(null, '', window.location.pathname);
    activeId.value = '';
}

onMounted(() => {
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    sectionObserver = new IntersectionObserver(
        (entries) => {
            const visible = entries
                .filter((entry) => entry.isIntersecting)
                .sort((a, b) => b.intersectionRatio - a.intersectionRatio);

            if (visible.length > 0) {
                activeId.value = visible[0].target.id;
            }
        },
        { rootMargin: '-30% 0px -55% 0px', threshold: [0, 0.2, 0.5] }
    );

    navItems.forEach((item) => {
        const section = document.getElementById(item.id);

        if (section) {
            sectionObserver.observe(section);
        }
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    sectionObserver?.disconnect();
    document.body.style.overflow = '';
});
</script>

<template>
    <header class="lp-nav" :class="{ 'lp-nav-scrolled': scrolled }">
        <div class="lp-container flex h-[4.5rem] items-center justify-between gap-4">
            <a
                href="#top"
                class="group flex items-center gap-2.5 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-indigo-400"
                aria-label="Syntexis — kembali ke atas"
                @click.prevent="goTop"
            >
                <BrandMark :size="34" glow />
                <span class="flex flex-col leading-none">
                    <span class="text-[1.02rem] font-bold tracking-[-0.035em] text-white">Syntexis</span>
                    <span class="lp-mono mt-1 text-[8.5px] font-medium uppercase tracking-[0.24em] text-indigo-300/80">Unified EAI</span>
                </span>
            </a>

            <nav class="hidden items-center gap-7 lg:flex" aria-label="Navigasi utama">
                <a
                    v-for="item in navItems"
                    :key="item.id"
                    :href="`#${item.id}`"
                    class="lp-nav-link"
                    :aria-current="activeId === item.id ? 'true' : undefined"
                    @click.prevent="goTo(item.id)"
                >
                    {{ item.label }}
                </a>
            </nav>

            <div class="flex items-center gap-2">
                <template v-if="isAuthenticated">
                    <Link :href="route('dashboard')" class="lp-btn lp-btn-primary !px-4 !py-2.5">
                        Buka dashboard
                        <Icon name="chevron-right" :size="15" />
                    </Link>
                </template>
                <template v-else>
                    <Link :href="route('login')" class="lp-btn lp-btn-quiet hidden !px-3 !py-2.5 sm:inline-flex">
                        Masuk
                    </Link>
                    <Link :href="route('register')" class="lp-btn lp-btn-primary hidden !px-4 !py-2.5 sm:inline-flex">
                        Mulai gratis
                        <Icon name="chevron-right" :size="15" />
                    </Link>
                </template>

                <button
                    type="button"
                    class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-white/10 bg-white/[0.03] text-slate-300 transition hover:border-indigo-400/40 hover:bg-white/[0.06] hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 lg:hidden"
                    :aria-expanded="mobileOpen"
                    aria-controls="landing-mobile-menu"
                    aria-label="Buka menu navigasi"
                    @click="toggleMobile"
                >
                    <Icon :name="mobileOpen ? 'x' : 'menu'" :size="19" />
                </button>
            </div>
        </div>

        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="-translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="-translate-y-2 opacity-0"
        >
            <div v-if="mobileOpen" id="landing-mobile-menu" class="lp-mobile-panel lg:hidden">
                <nav class="lp-container grid gap-1 py-4" aria-label="Navigasi mobile">
                    <a
                        v-for="item in navItems"
                        :key="item.id"
                        :href="`#${item.id}`"
                        class="flex items-center justify-between rounded-xl px-3 py-3 text-sm font-medium text-slate-300 transition hover:bg-white/[0.04] hover:text-white"
                        @click.prevent="goTo(item.id)"
                    >
                        {{ item.label }}
                        <Icon name="chevron-right" :size="15" class="text-slate-500" />
                    </a>
                </nav>
                <div class="lp-container grid gap-2 border-t border-white/5 py-4">
                    <template v-if="isAuthenticated">
                        <Link :href="route('dashboard')" class="lp-btn lp-btn-primary w-full" @click="closeMobile">
                            Buka dashboard
                            <Icon name="chevron-right" :size="16" />
                        </Link>
                    </template>
                    <template v-else>
                        <Link :href="route('register')" class="lp-btn lp-btn-primary w-full" @click="closeMobile">
                            Mulai gratis
                            <Icon name="chevron-right" :size="16" />
                        </Link>
                        <Link :href="route('login')" class="lp-btn lp-btn-ghost w-full" @click="closeMobile">
                            Masuk ke workspace demo
                        </Link>
                    </template>
                </div>
            </div>
        </Transition>
    </header>
</template>

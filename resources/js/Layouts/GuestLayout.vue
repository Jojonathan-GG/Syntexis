<script setup>
import Icon from '../Components/Ui/Icon.vue';
import '../../css/uiverse.css';

const currentYear = new Date().getFullYear();
</script>

<template>
    <div data-uiverse class="flex min-h-screen text-[#f2f1ee]">
        <div class="uv-mesh" aria-hidden="true" />

        <!-- Mobile logo fallback -->
        <div class="fixed left-5 top-5 z-10 flex items-center gap-2.5 lg:hidden">
            <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#d6462f] text-white">
                <Icon name="layers" :size="18" />
            </span>
            <p class="text-lg font-extrabold tracking-tight">Syntexis</p>
        </div>

        <div class="flex flex-1 items-center justify-center px-5 py-12 sm:px-8">
            <div class="w-full max-w-[26rem]">
                <div class="uv-glass p-7 sm:p-8">
                    <slot />
                </div>
            </div>
        </div>

        <!-- Live-stat side panel -->
        <aside class="relative z-[1] hidden w-[42%] flex-col justify-between p-12 xl:flex">
            <div class="uv-glow-orb left-1/4 top-10 h-72 w-72 bg-[#d6462f]/25" aria-hidden="true" />
            <div class="uv-glow-orb uv-glow-orb--slow bottom-16 right-10 h-80 w-80 bg-[#783ca0]/20" aria-hidden="true" />

            <div class="relative flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#d6462f] text-white shadow-[0_8px_24px_rgba(214,70,47,0.4)]">
                    <Icon name="layers" :size="20" />
                </span>
                <div>
                    <p class="text-lg font-extrabold tracking-tight">Syntexis</p>
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#e9694f]">Unified EAI</p>
                </div>
            </div>

            <div class="relative max-w-md">
                <div class="uv-accent-rule mb-5" aria-hidden="true" />
                <h2 class="text-4xl font-extrabold leading-[1.1] tracking-[-0.03em]">
                    Fuse every system.<br />
                    Surface every insight.
                </h2>
                <p class="mt-5 text-sm leading-relaxed text-[#f2f1ee]/60">
                    Connect your ERP, CRM, databases and SaaS tools. Normalize complex data into a canonical model and turn it into decisions — from one workspace.
                </p>

                <dl class="mt-10 grid grid-cols-3 gap-6 border-t border-white/10 pt-7">
                    <div>
                        <dd class="uv-stat-numeral text-3xl">8+</dd>
                        <dt class="mt-1 text-[11px] text-[#f2f1ee]/50">Connectors</dt>
                    </div>
                    <div>
                        <dd class="uv-stat-numeral text-3xl">50k</dd>
                        <dt class="mt-1 text-[11px] text-[#f2f1ee]/50">Rows / run</dt>
                    </div>
                    <div>
                        <dd class="uv-stat-numeral text-3xl">RBAC</dd>
                        <dt class="mt-1 text-[11px] text-[#f2f1ee]/50">By design</dt>
                    </div>
                </dl>
            </div>

            <p class="relative text-xs text-[#f2f1ee]/40">© {{ currentYear }} Syntexis. Enterprise integration intelligence.</p>
        </aside>
    </div>
</template>

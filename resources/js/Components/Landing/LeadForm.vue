<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';

const form = useForm({
    name: '',
    email: '',
    company: '',
    team_size: '',
    message: '',
    website: '',
});

const clientErrors = ref({});
const submitted = ref(false);
const submittedName = ref('');

const errorFor = (field) => clientErrors.value[field] ?? form.errors[field] ?? '';
const hasError = (field) => Boolean(errorFor(field));

const teamSizes = [
    { value: '', label: 'Pilih ukuran tim' },
    { value: '1-10', label: '1–10 orang' },
    { value: '11-50', label: '11–50 orang' },
    { value: '51-200', label: '51–200 orang' },
    { value: '200+', label: '200+ orang' },
];

const characterCount = computed(() => form.message.length);
const trimValue = (value) => (typeof value === 'string' ? value.trim() : value);

function validateField(field) {
    const next = { ...clientErrors.value };

    if (field === 'name') {
        if (trimValue(form.name).length < 2) {
            next.name = 'Nama minimal 2 karakter.';
        } else {
            delete next.name;
        }
    }

    if (field === 'email') {
        const pattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

        if (!pattern.test(trimValue(form.email))) {
            next.email = 'Masukkan alamat email yang valid.';
        } else {
            delete next.email;
        }
    }

    if (field === 'company' && form.company.length > 120) {
        next.company = 'Nama perusahaan maksimal 120 karakter.';
    } else if (field === 'company') {
        delete next.company;
    }

    if (field === 'message' && form.message.length > 1000) {
        next.message = 'Pesan maksimal 1.000 karakter.';
    } else if (field === 'message') {
        delete next.message;
    }

    clientErrors.value = next;
}

function clearClientError(field) {
    if (clientErrors.value[field]) {
        const next = { ...clientErrors.value };
        delete next[field];
        clientErrors.value = next;
    }

    if (form.errors[field]) {
        form.clearErrors(field);
    }
}

function validateAll() {
    ['name', 'email', 'company', 'message'].forEach(validateField);

    return Object.keys(clientErrors.value).length === 0;
}

function submit() {
    if (!validateAll()) {
        return;
    }

    form.transform((data) => ({
        ...data,
        name: trimValue(data.name),
        email: trimValue(data.email),
        company: trimValue(data.company),
        message: trimValue(data.message),
    })).post(route('demo-request.store'), {
        preserveScroll: true,
        onSuccess: () => {
            submittedName.value = form.name;
            submitted.value = true;
            clientErrors.value = {};
            form.reset();
        },
    });
}

function sendAnother() {
    submitted.value = false;
    submittedName.value = '';
}
</script>

<template>
    <div class="lp-card lp-card-glow p-5 sm:p-7">
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
            mode="out-in"
        >
            <div v-if="submitted" key="success" class="flex min-h-[26rem] flex-col items-center justify-center text-center">
                <span class="flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-400/25 bg-emerald-400/10 text-emerald-300">
                    <Icon name="check" :size="24" />
                </span>
                <h3 class="mt-5 text-xl font-semibold tracking-tight text-white">Permintaan terkirim</h3>
                <p class="mt-2 max-w-sm text-sm leading-relaxed text-slate-400">
                    Terima kasih{{ submittedName ? `, ${submittedName}` : '' }}. Permintaan akses awal Anda sudah tersimpan.
                    Kami akan menghubungi Anda saat kuota beta berikutnya dibuka.
                </p>
                <div class="mt-6 flex flex-wrap items-center justify-center gap-2">
                    <button type="button" class="lp-btn lp-btn-ghost !py-2.5 text-xs" @click="sendAnother">
                        Kirim permintaan lain
                    </button>
                    <a href="#workflow" class="lp-btn lp-btn-quiet !py-2.5 text-xs">
                        Lihat alur kerja
                        <Icon name="chevron-right" :size="13" />
                    </a>
                </div>
            </div>

            <form v-else key="form" novalidate class="space-y-4" @submit.prevent="submit">
                <div>
                    <p class="font-mono text-[9px] uppercase tracking-[0.2em] text-indigo-300/80">Early access</p>
                    <h3 class="mt-2 text-lg font-semibold tracking-tight text-white">Minta akses awal</h3>
                    <p class="mt-1 text-xs leading-relaxed text-slate-400">
                        Ceritakan sedikit tentang tim Anda. Kami akan menghubungi saat kuota beta berikutnya dibuka.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="lead-name" class="lp-label">Nama</label>
                        <input
                            id="lead-name"
                            v-model="form.name"
                            type="text"
                            class="lp-input"
                            placeholder="Nama lengkap"
                            autocomplete="name"
                            :aria-invalid="hasError('name')"
                            :aria-describedby="hasError('name') ? 'lead-name-error' : undefined"
                            @blur="validateField('name')"
                            @input="clearClientError('name')"
                        />
                        <p v-if="hasError('name')" id="lead-name-error" class="mt-1.5 text-[11px] text-rose-300">{{ errorFor('name') }}</p>
                    </div>

                    <div>
                        <label for="lead-email" class="lp-label">Email kerja</label>
                        <input
                            id="lead-email"
                            v-model="form.email"
                            type="email"
                            class="lp-input"
                            placeholder="nama@perusahaan.com"
                            autocomplete="email"
                            :aria-invalid="hasError('email')"
                            :aria-describedby="hasError('email') ? 'lead-email-error' : undefined"
                            @blur="validateField('email')"
                            @input="clearClientError('email')"
                        />
                        <p v-if="hasError('email')" id="lead-email-error" class="mt-1.5 text-[11px] text-rose-300">{{ errorFor('email') }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="lead-company" class="lp-label">Perusahaan <span class="font-normal text-slate-600">(opsional)</span></label>
                        <input
                            id="lead-company"
                            v-model="form.company"
                            type="text"
                            class="lp-input"
                            placeholder="Nama organisasi"
                            autocomplete="organization"
                            :aria-invalid="hasError('company')"
                            :aria-describedby="hasError('company') ? 'lead-company-error' : undefined"
                            @blur="validateField('company')"
                            @input="clearClientError('company')"
                        />
                        <p v-if="hasError('company')" id="lead-company-error" class="mt-1.5 text-[11px] text-rose-300">{{ errorFor('company') }}</p>
                    </div>

                    <div>
                        <label for="lead-team" class="lp-label">Ukuran tim <span class="font-normal text-slate-600">(opsional)</span></label>
                        <div class="relative">
                            <select
                                id="lead-team"
                                v-model="form.team_size"
                                class="lp-input appearance-none pr-9"
                                :aria-invalid="hasError('team_size')"
                            >
                                <option v-for="team in teamSizes" :key="team.value" :value="team.value">{{ team.label }}</option>
                            </select>
                            <Icon name="chevron-down" :size="14" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-slate-500" />
                        </div>
                        <p v-if="hasError('team_size')" class="mt-1.5 text-[11px] text-rose-300">{{ errorFor('team_size') }}</p>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <label for="lead-message" class="lp-label">Kebutuhan Anda <span class="font-normal text-slate-600">(opsional)</span></label>
                        <span class="font-mono text-[9px]" :class="characterCount > 1000 ? 'text-rose-300' : 'text-slate-600'">{{ characterCount }}/1000</span>
                    </div>
                    <textarea
                        id="lead-message"
                        v-model="form.message"
                        rows="3"
                        class="lp-input resize-none"
                        placeholder="Misalnya: menyatukan data ERP, CRM, dan pembayaran ke satu dataset kanonik."
                        :aria-invalid="hasError('message')"
                        :aria-describedby="hasError('message') ? 'lead-message-error' : undefined"
                        @blur="validateField('message')"
                        @input="clearClientError('message')"
                    />
                    <p v-if="hasError('message')" id="lead-message-error" class="mt-1.5 text-[11px] text-rose-300">{{ errorFor('message') }}</p>
                </div>

                <!-- Honeypot -->
                <div class="absolute -left-[9999px] top-auto h-px w-px overflow-hidden" aria-hidden="true">
                    <label for="lead-website">Website</label>
                    <input id="lead-website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                </div>

                <button type="submit" class="lp-btn lp-btn-primary w-full !py-3" :disabled="form.processing">
                    <template v-if="form.processing">
                        <Icon name="refresh" :size="15" class="animate-spin" />
                        Mengirim...
                    </template>
                    <template v-else>
                        Kirim permintaan
                        <Icon name="chevron-right" :size="15" />
                    </template>
                </button>

                <p class="text-center text-[10px] leading-relaxed text-slate-500">
                    Data hanya digunakan untuk kebutuhan akses beta Syntexis. Tidak ada email promosi.
                </p>
            </form>
        </Transition>
    </div>
</template>

<script setup>
import Icon from '@/Components/Ui/Icon.vue';

const connectors = [
    { label: 'REST / JSON API', icon: 'api' },
    { label: 'PostgreSQL', icon: 'database' },
    { label: 'MySQL', icon: 'database' },
    { label: 'CSV / Excel', icon: 'file' },
    { label: 'SFTP', icon: 'folder' },
    { label: 'Webhook', icon: 'bolt' },
    { label: 'Salesforce', icon: 'cloud' },
    { label: 'Stripe', icon: 'card' },
];
</script>

<template>
    <div class="lp-marquee" aria-label="Tipe konektor yang didukung Syntexis">
        <div class="lp-marquee-track">
            <div class="lp-marquee-group">
                <span v-for="connector in connectors" :key="connector.label" class="lp-connector-pill">
                    <Icon :name="connector.icon" :size="14" class="text-indigo-300/80" />
                    {{ connector.label }}
                </span>
            </div>
            <div class="lp-marquee-group" aria-hidden="true">
                <span v-for="connector in connectors" :key="`${connector.label}-copy`" class="lp-connector-pill">
                    <Icon :name="connector.icon" :size="14" class="text-indigo-300/80" />
                    {{ connector.label }}
                </span>
            </div>
        </div>
    </div>
</template>

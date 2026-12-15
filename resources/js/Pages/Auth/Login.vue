<script setup>
import AuthPanel from '@/Components/Auth/AuthPanel.vue';

defineProps({
    canResetPassword: { type: Boolean, default: false },
    status: { type: String, default: '' },
});
</script>

<template>
    <AuthPanel initial-mode="login" :can-reset-password="canResetPassword" :status="status" />
</template>

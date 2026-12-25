<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';

const { t } = useI18n();
const email = ref('');
const loading = ref(false);
const sent = ref(false);
const error = ref('');

async function submit() {
    error.value = '';
    loading.value = true;
    try {
        await api('POST', '/api/v1/auth/password/forgot', { email: email.value });
        sent.value = true;
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 429 ? t('auth.tooMany') : t('auth.genericError');
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight">{{ t('auth.forgotTitle') }}</h1>
        <p v-if="sent" role="status" class="m-0">{{ t('auth.forgotSent') }}</p>
        <form v-else novalidate class="flex flex-col gap-4" @submit.prevent="submit">
            <p class="m-0 text-[var(--muted)]">{{ t('auth.forgotText') }}</p>
            <UiInput v-model="email" type="email" :label="t('auth.email')" required :error="error" />
            <UiButton type="submit" variant="primary" :loading="loading" :disabled="!email">{{ t('auth.forgotSubmit') }}</UiButton>
        </form>
        <RouterLink :to="{ name: 'login' }" class="text-sm">{{ t('auth.backToSignIn') }}</RouterLink>
    </div>
</template>

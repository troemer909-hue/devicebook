<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const route = useRoute();

const code = ref('');
const loading = ref(false);
const error = ref('');

async function submit() {
    error.value = '';
    loading.value = true;
    try {
        await auth.verifyMfa(code.value.replace(/\s+/g, ''));
        await router.push(typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : { name: 'dashboard' });
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 422 ? t('auth.mfaFail') : t('auth.genericError');
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <form novalidate class="flex flex-col gap-4" @submit.prevent="submit">
        <h1 class="m-0 text-2xl font-bold tracking-tight">{{ t('auth.mfaTitle') }}</h1>
        <p class="m-0 text-[var(--muted)]">{{ t('auth.mfaText') }}</p>
        <UiInput v-model="code" :label="t('auth.mfaCode')" :hint="t('auth.mfaRecoveryHint')" required :error="error" />
        <UiButton type="submit" variant="primary" :loading="loading" :disabled="!code">{{ t('auth.mfaSubmit') }}</UiButton>
    </form>
</template>

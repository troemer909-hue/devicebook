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

const email = ref('');
const password = ref('');
const loading = ref(false);
const error = ref('');

async function submit() {
    error.value = '';
    loading.value = true;
    try {
        const result = await auth.login(email.value, password.value);
        if (result === 'mfa' || result === 'mfa-setup') {
            await router.push({ name: result === 'mfa' ? 'login-mfa' : 'login-mfa-setup', query: route.query.redirect ? { redirect: String(route.query.redirect) } : undefined });
        } else {
            await router.push(typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : { name: 'dashboard' });
        }
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 429 ? t('auth.tooMany') : e instanceof ApiError && e.status === 422 ? e.message : t('auth.genericError');
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <form novalidate class="flex flex-col gap-4" @submit.prevent="submit">
        <h1 class="m-0 text-2xl font-bold tracking-tight">{{ t('auth.signIn') }}</h1>
        <UiInput v-model="email" type="email" :label="t('auth.email')" required />
        <UiInput v-model="password" type="password" :label="t('auth.password')" required :error="error" />
        <UiButton type="submit" variant="primary" :loading="loading" :disabled="!email || !password">{{ t('auth.signInAction') }}</UiButton>
        <RouterLink :to="{ name: 'forgot-password' }" class="text-sm">{{ t('auth.forgot') }}</RouterLink>
    </form>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';

/** Zurücksetzen und Einladung annehmen (?invitation=1) – Ziel der Links aus den E-Mails. */
const { t } = useI18n();
const route = useRoute();
const router = useRouter();

const token = computed(() => String(route.query.token ?? ''));
const email = computed(() => String(route.query.email ?? ''));
const invitation = computed(() => route.query.invitation === '1');
const linkValid = computed(() => token.value !== '' && email.value !== '');

const password = ref('');
const confirmation = ref('');
const loading = ref(false);
const error = ref('');
const done = ref(false);

const mismatch = computed(() => confirmation.value !== '' && password.value !== confirmation.value);

async function submit() {
    error.value = '';
    if (mismatch.value) return;
    loading.value = true;
    try {
        await api('POST', '/api/v1/auth/password/reset', {
            email: email.value,
            token: token.value,
            password: password.value,
            password_confirmation: confirmation.value,
        });
        done.value = true;
        await router.replace({ name: 'login' });
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) {
            error.value = e.errors.password?.[0] ?? e.message;
        } else {
            error.value = t('auth.genericError');
        }
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <h1 class="m-0 text-2xl font-bold tracking-tight">{{ invitation ? t('auth.invitationTitle') : t('auth.resetTitle') }}</h1>
        <p v-if="!linkValid" role="alert" class="m-0">{{ t('auth.invalidLink') }}</p>
        <form v-else novalidate class="flex flex-col gap-4" @submit.prevent="submit">
            <p v-if="invitation" class="m-0 text-[var(--muted)]">{{ t('auth.invitationText') }}</p>
            <UiInput v-model="password" type="password" :label="t('auth.newPassword')" :hint="t('auth.passwordHint')" required :error="error" />
            <UiInput v-model="confirmation" type="password" :label="t('auth.confirmPassword')" required :error="mismatch ? t('auth.passwordMismatch') : ''" />
            <UiButton type="submit" variant="primary" :loading="loading" :disabled="!password || !confirmation || mismatch">
                {{ invitation ? t('auth.invitationSubmit') : t('auth.resetSubmit') }}
            </UiButton>
        </form>
        <RouterLink :to="{ name: 'login' }" class="text-sm">{{ t('auth.backToSignIn') }}</RouterLink>
    </div>
</template>

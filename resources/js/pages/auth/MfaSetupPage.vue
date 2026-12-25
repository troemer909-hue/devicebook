<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { useAuthStore, type MfaSetupData } from '../../stores/auth';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';

/** Einrichtung des zweiten Faktors: QR-Code scannen, Code bestätigen, Wiederherstellungscodes einmalig sichern. */
const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const route = useRoute();

const data = ref<MfaSetupData | null>(null);
const code = ref('');
const codes = ref<string[] | null>(null);
const loading = ref(true);
const submitting = ref(false);
const error = ref('');

onMounted(async () => {
    try {
        data.value = await auth.startMfaSetup();
    } catch {
        error.value = t('auth.genericError');
    } finally {
        loading.value = false;
    }
});

async function confirm() {
    error.value = '';
    submitting.value = true;
    try {
        codes.value = await auth.confirmMfaSetup(code.value.replace(/\s+/g, ''));
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 422 ? t('auth.mfaFail') : t('auth.genericError');
    } finally {
        submitting.value = false;
    }
}

async function done() {
    await router.push(typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : { name: 'dashboard' });
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <template v-if="codes">
            <h1 class="m-0 text-2xl font-bold tracking-tight">{{ t('auth.recoveryTitle') }}</h1>
            <p class="m-0 text-[var(--muted)]">{{ t('auth.recoveryText') }}</p>
            <ul class="m-0 grid list-none grid-cols-2 gap-2 p-0 font-mono text-sm" data-test="recovery-codes">
                <li v-for="c in codes" :key="c">{{ c }}</li>
            </ul>
            <UiButton variant="primary" @click="done">{{ t('auth.recoveryDone') }}</UiButton>
        </template>
        <template v-else>
            <h1 class="m-0 text-2xl font-bold tracking-tight">{{ t('auth.mfaSetupTitle') }}</h1>
            <p class="m-0 text-[var(--muted)]">{{ t('auth.mfaSetupText') }}</p>
            <p v-if="loading" role="status">{{ t('common.loading') }}</p>
            <template v-else-if="data">
                <!-- SVG wird vom eigenen Server erzeugt (Aufbau aus otpauth-URI), keine Fremdinhalte -->
                <div class="mx-auto w-56 rounded-lg bg-white p-2" data-test="qr" v-html="data.qr_svg" />
                <p class="m-0 text-sm"><span class="text-[var(--muted)]">{{ t('auth.mfaSecret') }}:</span> <code data-test="secret">{{ data.secret }}</code></p>
                <form novalidate class="flex flex-col gap-4" @submit.prevent="confirm">
                    <UiInput v-model="code" :label="t('auth.mfaCode')" required :error="error" />
                    <UiButton type="submit" variant="primary" :loading="submitting" :disabled="!code">{{ t('auth.mfaSetupSubmit') }}</UiButton>
                </form>
            </template>
            <p v-else role="alert">{{ error }}</p>
        </template>
    </div>
</template>

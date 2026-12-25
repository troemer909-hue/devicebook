<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../../api/client';
import UiButton from '../../components/ui/UiButton.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const state = ref<'loading' | 'invalid' | 'error'>('loading');

onMounted(async () => {
    try {
        const res = await api<{ data: { device_id: string } }>('POST', '/api/v1/qr/resolve', { token: String(route.params.token) });
        await router.replace({ name: 'device', params: { id: res.data.device_id } });
    } catch (e) {
        // Jede Ablehnung (unbekannt, deaktiviert, fremd, nicht berechtigt) sieht gleich aus; nur Netzfehler werden getrennt gemeldet.
        state.value = (e as { status?: number }).status === 404 ? 'invalid' : 'error';
    }
});
</script>

<template>
    <section>
        <UiPageHeader :title="t('devices.qrTitle')" />
        <p v-if="state === 'loading'" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <UiEmptyState v-else-if="state === 'invalid'" :title="t('devices.qrInvalid')" :text="t('devices.qrInvalidText')" data-test="invalid">
            <UiButton @click="router.push({ name: 'scan' })">{{ t('devices.scanAgain') }}</UiButton>
        </UiEmptyState>
        <div v-else role="alert" class="flex items-center gap-3"><span>{{ t('devices.loadFailed') }}</span><UiButton @click="router.go(0)">{{ t('common.retry') }}</UiButton></div>
    </section>
</template>

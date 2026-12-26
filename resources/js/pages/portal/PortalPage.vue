<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';

interface Dev { id: string; name: string; serial_number: string | null; operating_status?: string }

/** Kundenportal (DB-091): reduzierte Startseite mit Geräten, Störungsmeldung und Export der eigenen Daten. Was Kunden sehen, begrenzen allein Rolle und Kundenzuordnung im Backend. */
const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const devices = ref<Dev[]>([]);
const loading = ref(true);
const failed = ref(false);

async function load() {
    try { devices.value = (await api<{ data: Dev[] }>('GET', '/api/v1/devices?per_page=50')).data; } catch { failed.value = true; } finally { loading.value = false; }
}
async function exportOwn() {
    try { await api('POST', '/api/v1/exports/reports', { type: 'inventory' }); toast.push(t('portal.exportStarted'), 'ok'); } catch (e) {
        toast.push(e instanceof ApiError ? e.message : t('auth.genericError'), 'error');
    }
}
onMounted(load);
</script>

<template>
    <section>
        <UiPageHeader :title="t('portal.title')" :subtitle="t('portal.subtitle')" />
        <div class="mb-4 flex flex-wrap gap-2">
            <RouterLink v-if="auth.can('service.create')" to="/service/neu" class="inline-flex min-h-11 items-center rounded-lg px-4 font-medium" style="background: var(--accent, #2563eb); color: #fff" data-test="report-fault">{{ t('portal.reportFault') }}</RouterLink>
            <RouterLink v-if="auth.can('service.view')" to="/service" class="inline-flex min-h-11 items-center rounded-lg border px-4" style="border-color: var(--line3)">{{ t('portal.myRequests') }}</RouterLink>
            <UiButton v-if="auth.can('devices.export')" data-test="export" @click="exportOwn">{{ t('portal.export') }}</UiButton>
            <RouterLink v-if="auth.can('devices.export')" to="/berichte" class="inline-flex min-h-11 items-center">{{ t('portal.reports') }}</RouterLink>
        </div>
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('portal.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <p v-else-if="devices.length === 0" data-test="empty">{{ t('portal.noDevices') }}</p>
        <ul v-else class="m-0 grid list-none gap-3 p-0 sm:grid-cols-2" data-test="devices">
            <li v-for="d in devices" :key="d.id" class="rounded-lg border p-3" style="border-color: var(--line3)">
                <RouterLink :to="`/geraete/${d.id}`" class="font-semibold">{{ d.name }}</RouterLink>
                <span v-if="d.serial_number" class="block text-sm" style="color: var(--muted)">{{ d.serial_number }}</span>
            </li>
        </ul>
    </section>
</template>

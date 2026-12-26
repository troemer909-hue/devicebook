<script setup lang="ts">
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError, fetchBlob } from '../../api/client';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';

interface Run { id: string; kind: string; status: string; total: number | null; error: string | null; downloadable: boolean; created_at: string; created_by_name: string | null }

/** Berichtscenter (DB-094): Bericht mit Parametern anfordern, Verlauf, Download nur für Berechtigte; Fehlschläge sichtbar. */
const { t, d } = useI18n();
const toast = useToastStore();
const TYPES = ['inventory', 'deadlines', 'service', 'warranties', 'device_file'];
const form = reactive({ type: 'inventory', from: '', to: '', device_id: '' });
const runs = ref<Run[]>([]);
const loading = ref(true);
const failed = ref(false);
const errors = ref<Record<string, string[]>>({});
let timer: ReturnType<typeof setInterval> | undefined;
const tone = (s: string) => ({ done: 'ok', failed: 'over', pending: 'soon', running: 'soon' })[s] as 'ok' | 'over' | 'soon' ?? 'na';

async function load() {
    try { runs.value = (await api<{ data: Run[] }>('GET', '/api/v1/exports')).data; failed.value = false; } catch { failed.value = true; } finally { loading.value = false; }
}
async function start() {
    errors.value = {};
    const body: Record<string, string> = { type: form.type };
    for (const k of ['from', 'to', 'device_id'] as const) if (form[k]) body[k] = form[k];
    try { await api('POST', '/api/v1/exports/reports', body); toast.push(t('rep.started'), 'ok'); await load(); } catch (e) {
        if (e instanceof ApiError) errors.value = e.errors;
        toast.push(t('rep.startFailed'), 'error');
    }
}
async function download(r: Run) {
    try {
        const blob = await fetchBlob(`/api/v1/exports/${r.id}/download`);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `${r.kind}-${r.id}`;
        a.click();
        URL.revokeObjectURL(a.href);
    } catch { toast.push(t('rep.downloadFailed'), 'error'); }
}
onMounted(() => { void load(); timer = setInterval(() => { if (runs.value.some((r) => ['pending', 'running'].includes(r.status))) void load(); }, 5000); });
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <section>
        <UiPageHeader :title="t('rep.title')" :subtitle="t('rep.subtitle')" />
        <form class="mb-6 flex max-w-xl flex-col gap-3" @submit.prevent="start">
            <UiSelect v-model="form.type" :label="t('rep.type')" :options="TYPES.map((x) => ({ value: x, label: t(`rep.types.${x}`) }))" data-test="type" />
            <UiInput v-model="form.from" type="date" :label="t('rep.from')" :error="errors.from?.[0]" />
            <UiInput v-model="form.to" type="date" :label="t('rep.to')" :error="errors.to?.[0]" />
            <UiInput v-if="form.type === 'device_file'" v-model="form.device_id" :label="t('rep.deviceId')" :error="errors.device_id?.[0]" data-test="device-id" />
            <div><UiButton variant="primary" type="submit" data-test="start">{{ t('rep.start') }}</UiButton></div>
        </form>
        <h2 class="text-base">{{ t('rep.history') }}</h2>
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('rep.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <p v-else-if="runs.length === 0" data-test="empty">{{ t('rep.empty') }}</p>
        <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
            <li v-for="r in runs" :key="r.id" class="flex flex-wrap items-center gap-3 rounded-lg border p-3" style="border-color: var(--line3)" data-test="run">
                <span class="font-semibold">{{ t(`rep.types.${r.kind}`, r.kind) }}</span>
                <UiPill :tone="tone(r.status)">{{ t(`rep.statuses.${r.status}`) }}</UiPill>
                <span class="text-sm">{{ d(new Date(r.created_at), 'short') }}<template v-if="r.created_by_name"> · {{ r.created_by_name }}</template></span>
                <span v-if="r.status === 'failed'" role="alert" class="text-sm" data-test="failure">{{ t('rep.failed') }}<template v-if="r.error">: {{ r.error }}</template></span>
                <UiButton v-if="r.downloadable" data-test="download" @click="download(r)">{{ t('rep.download') }}</UiButton>
            </li>
        </ul>
    </section>
</template>

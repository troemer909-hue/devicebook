<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError, fetchBlob } from '../../api/client';
import { useToastStore } from '../../stores/toast';
import UiButton from '../ui/UiButton.vue';

/**
 * PDF-Protokoll anfordern und herunterladen (DB-073/074/075). Das Protokoll wird im Hintergrund erzeugt; hier wird bis zur Fertigstellung
 * nachgefragt und das PDF dann über die berechtigte Dokumentroute abgerufen. Ein bereits fertiges Protokoll gleicher Eingabe wird vom Server wiederverwendet.
 */
const props = defineProps<{ deviceId: string; reportType: 'device_sheet' | 'maintenance_report' | 'inspection_report' | 'service_report'; subjectId?: string; label?: string }>();
const { t } = useI18n();
const toast = useToastStore();
const busy = ref(false);
let stopped = false;
onBeforeUnmount(() => { stopped = true; });

type Report = { id: string; status: string; document_version_id: string | null; error: string | null };
const POLL_MS = 1000;
const MAX_TRIES = 40;
const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));

async function run() {
    busy.value = true;
    try {
        let report = (await api<{ data: Report }>('POST', `/api/v1/devices/${props.deviceId}/reports`, { report_type: props.reportType, subject_id: props.subjectId })).data;
        for (let n = 0; report.status !== 'done' && report.status !== 'failed' && n < MAX_TRIES && !stopped; n++) {
            await wait(POLL_MS);
            report = (await api<{ data: Report }>('GET', `/api/v1/reports/${report.id}`)).data;
        }
        if (stopped) return;
        if (report.status === 'failed') throw new Error('failed');
        if (report.status !== 'done' || !report.document_version_id) {
            toast.push(t('reportPdf.slow'), 'error');
            return;
        }
        const blob = await fetchBlob(`/api/v1/document-versions/${report.document_version_id}/download`);
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `${props.reportType}-${(props.subjectId ?? props.deviceId).slice(0, 8)}.pdf`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
        toast.push(t('reportPdf.ready'), 'ok');
    } catch (e) {
        toast.push(e instanceof ApiError && e.status === 423 ? t('reportPdf.scanning') : t('reportPdf.failed'), 'error');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiButton :loading="busy" :disabled="busy" data-test="report-pdf" @click="run">{{ label ?? t('reportPdf.create') }}</UiButton>
</template>

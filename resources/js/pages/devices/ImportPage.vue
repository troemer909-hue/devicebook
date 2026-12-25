<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { api, ApiError, apiUpload, fetchBlob } from '../../api/client';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';

interface Run {
    id: string; original_name: string; source_encoding: string; delimiter: string; columns: string[]; sample: string[][]; mapping: Record<string, string>;
    status: 'uploaded' | 'running' | 'dry_run_done' | 'done' | 'failed' | 'cancelled'; last_mode: 'dry' | 'real' | null;
    total_rows: number; processed: number; created_count: number; failed_count: number; error_sample: { line: number; messages: string[] }[]; has_report: boolean; error: string | null;
}
interface Target { key: string; field: boolean; label?: string; required: boolean }
interface Template { id: string; name: string }
interface Named { id: string; name: string }

const { t } = useI18n();
const toast = useToastStore();
const router = useRouter();

type Step = 'file' | 'mapping' | 'dry' | 'run';
const step = ref<Step>('file');
const STEPS: Step[] = ['file', 'mapping', 'dry', 'run'];
const organizations = ref<Named[]>([]);
const types = ref<Named[]>([]);
const templates = ref<Template[]>([]);
const targets = ref<Target[]>([]);
const run = ref<Run | null>(null);
const file = ref<File | null>(null);
const pick = reactive({ organization_id: '', device_type_id: '' });
const progress = ref<number | null>(null);
const busy = ref(false);
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
const mapping = reactive<Record<string, string>>({});
const saveAs = ref('');
const templateId = ref('');
const confirmed = ref(false);

onMounted(async () => {
    try {
        [organizations.value, types.value] = await Promise.all([
            api<{ data: Named[] }>('GET', '/api/v1/organizations').then((r) => r.data),
            api<{ data: Named[] }>('GET', '/api/v1/catalog/device-types').then((r) => r.data),
        ]);
    } catch {
        toast.push(t('imports.loadFailed'), 'error');
    }
});

function onFile(e: Event) {
    file.value = (e.target as HTMLInputElement).files?.[0] ?? null;
}
const canUpload = computed(() => !busy.value && file.value !== null && pick.organization_id !== '' && pick.device_type_id !== '');

function apply(r: Run) {
    run.value = r;
    for (const k of Object.keys(mapping)) delete mapping[k];
    Object.assign(mapping, r.mapping ?? {});
}

async function upload() {
    busy.value = true;
    errors.value = {};
    try {
        const fd = new FormData();
        fd.append('file', file.value as File);
        fd.append('organization_id', pick.organization_id);
        fd.append('device_type_id', pick.device_type_id);
        const r = (await apiUpload<{ data: Run }>('/api/v1/imports', fd, (p) => (progress.value = p))).data;
        apply(r);
        const [tg, tp] = await Promise.all([api<{ data: Target[] }>('GET', `/api/v1/imports/${r.id}/targets`), api<{ data: Template[] }>('GET', '/api/v1/import-templates')]);
        targets.value = tg.data;
        templates.value = tp.data;
        step.value = 'mapping';
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(t('imports.uploadFailed'), 'error');
    } finally {
        busy.value = false;
        progress.value = null;
    }
}

const columnOptions = computed(() => [{ value: '', label: t('imports.notMapped') }, ...(run.value?.columns ?? []).map((c) => ({ value: c, label: c }))]);
const mapped = computed(() => Object.fromEntries(Object.entries(mapping).filter(([, v]) => v !== '')));
const duplicateColumns = computed(() => new Set(Object.values(mapped.value)).size !== Object.keys(mapped.value).length);
const canMap = computed(() => !busy.value && !!mapped.value.name && !duplicateColumns.value);

async function applyTemplate() {
    if (!templateId.value || !run.value) return;
    try {
        apply((await api<{ data: Run }>('PUT', `/api/v1/imports/${run.value.id}/mapping`, { template_id: templateId.value })).data);
    } catch {
        toast.push(t('imports.uploadFailed'), 'error');
    }
}
async function saveMapping() {
    busy.value = true;
    errors.value = {};
    try {
        apply((await api<{ data: Run }>('PUT', `/api/v1/imports/${run.value!.id}/mapping`, { mapping: mapped.value, ...(saveAs.value.trim() ? { save_as: saveAs.value.trim() } : {}) })).data);
        step.value = 'dry';
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(t('imports.uploadFailed'), 'error');
    } finally {
        busy.value = false;
    }
}

// ---- Läufe mit Fortschrittsanzeige
let timer: ReturnType<typeof setTimeout> | undefined;
async function poll() {
    try {
        run.value = (await api<{ data: Run }>('GET', `/api/v1/imports/${run.value!.id}`)).data;
    } catch {
        toast.push(t('imports.loadFailed'), 'error');
        return;
    }
    if (run.value.status === 'running') timer = setTimeout(poll, 1500);
}
async function start(dry: boolean) {
    busy.value = true;
    try {
        run.value = (await api<{ data: Run }>('POST', `/api/v1/imports/${run.value!.id}/run`, { dry_run: dry })).data;
        if (run.value.status === 'running') timer = setTimeout(poll, 1500);
    } catch (e) {
        toast.push(e instanceof ApiError && e.status === 409 ? e.message : t('imports.runFailed'), 'error');
    } finally {
        busy.value = false;
    }
}
async function cancel() {
    try {
        run.value = (await api<{ data: Run }>('POST', `/api/v1/imports/${run.value!.id}/cancel`)).data;
        clearTimeout(timer);
    } catch (e) {
        toast.push(e instanceof ApiError ? e.message : t('imports.runFailed'), 'error');
    }
}
async function downloadReport() {
    try {
        const url = URL.createObjectURL(await fetchBlob(`/api/v1/imports/${run.value!.id}/report`));
        const a = document.createElement('a');
        a.href = url;
        a.download = 'import-fehler.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    } catch {
        toast.push(t('imports.reportFailed'), 'error');
    }
}
onBeforeUnmount(() => clearTimeout(timer));

const percent = computed(() => (run.value && run.value.total_rows > 0 ? Math.round((run.value.processed / run.value.total_rows) * 100) : 0));
const running = computed(() => run.value?.status === 'running');
const targetLabel = (tg: Target) => (tg.field ? (tg.label ?? tg.key) : t(`imports.targets.${tg.key}`));
</script>

<template>
    <section>
        <UiPageHeader :title="t('imports.title')" :subtitle="t('imports.subtitle')">
            <template #actions><UiButton data-test="back" @click="router.push({ name: 'devices' })">{{ t('imports.back') }}</UiButton></template>
        </UiPageHeader>

        <ol class="m-0 mb-4 flex list-none flex-wrap gap-2 p-0" :aria-label="t('imports.steps')" data-test="steps">
            <li v-for="(s, i) in STEPS" :key="s" :aria-current="step === s ? 'step' : undefined">
                <UiPill :tone="step === s ? 'svc' : STEPS.indexOf(step) > i ? 'ok' : 'na'">{{ i + 1 }}. {{ t(`imports.step.${s}`) }}</UiPill>
            </li>
        </ol>

        <!-- 1 Datei -->
        <form v-if="step === 'file'" class="flex max-w-xl flex-col gap-4" novalidate data-test="step-file" @submit.prevent="upload">
            <UiSelect v-model="pick.organization_id" :label="t('imports.organization')" :options="[{ value: '', label: t('imports.choose') }, ...organizations.map((o) => ({ value: o.id, label: o.name }))]" :error="err('organization_id')" data-test="org" />
            <UiSelect v-model="pick.device_type_id" :label="t('imports.deviceType')" :options="[{ value: '', label: t('imports.choose') }, ...types.map((o) => ({ value: o.id, label: o.name }))]" :error="err('device_type_id')" data-test="type" />
            <label class="flex flex-col gap-1">
                <span class="text-sm font-semibold">{{ t('imports.file') }}</span>
                <input type="file" accept=".csv,.txt,text/csv" :disabled="busy" data-test="file" @change="onFile" />
                <span class="text-sm text-[var(--muted)]">{{ t('imports.fileHint') }}</span>
                <span v-if="err('file')" role="alert" class="text-sm text-[var(--danger)]" data-test="file-error">{{ err('file') }}</span>
            </label>
            <div v-if="progress !== null" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" class="h-2 w-full overflow-hidden rounded bg-[var(--border)]"><div class="h-full bg-[var(--accent)]" :style="{ width: `${progress}%` }" /></div>
            <div><UiButton variant="primary" type="submit" :disabled="!canUpload" data-test="upload">{{ t('imports.upload') }}</UiButton></div>
        </form>

        <!-- 2 Zuordnung -->
        <div v-else-if="step === 'mapping' && run" data-test="step-mapping">
            <p class="mt-0 text-sm text-[var(--muted)]" data-test="detected">{{ t('imports.detected', { name: run.original_name, rows: run.total_rows, encoding: run.source_encoding, delimiter: run.delimiter === 'tab' ? t('imports.tab') : run.delimiter }) }}</p>
            <div v-if="templates.length" class="mb-4 flex flex-wrap items-end gap-3">
                <UiSelect v-model="templateId" :label="t('imports.template')" :options="[{ value: '', label: t('imports.choose') }, ...templates.map((x) => ({ value: x.id, label: x.name }))]" data-test="template" />
                <UiButton :disabled="!templateId" data-test="apply-template" @click="applyTemplate">{{ t('imports.applyTemplate') }}</UiButton>
            </div>
            <table class="mb-4 w-full max-w-3xl border-collapse text-left" data-test="mapping-table">
                <caption class="sr-only">{{ t('imports.mappingCaption') }}</caption>
                <thead><tr><th class="p-2">{{ t('imports.targetField') }}</th><th class="p-2">{{ t('imports.sourceColumn') }}</th></tr></thead>
                <tbody>
                    <tr v-for="tg in targets" :key="tg.key" class="border-t border-[var(--border)]">
                        <td class="p-2">{{ targetLabel(tg) }}<span v-if="tg.required" class="text-[var(--danger)]"> *</span></td>
                        <td class="p-2"><UiSelect :model-value="mapping[tg.key] ?? ''" :label="targetLabel(tg)" :options="columnOptions" :data-test="`map-${tg.key}`" @update:model-value="(v: string) => (mapping[tg.key] = v)" /></td>
                    </tr>
                </tbody>
            </table>
            <p v-if="duplicateColumns" role="alert" class="text-[var(--danger)]" data-test="dup">{{ t('imports.duplicateColumn') }}</p>
            <p v-if="err('mapping')" role="alert" class="text-[var(--danger)]">{{ err('mapping') }}</p>
            <h2 class="text-base">{{ t('imports.preview') }}</h2>
            <div class="mb-4 overflow-x-auto">
                <table class="border-collapse text-left text-sm" data-test="sample">
                    <thead><tr><th v-for="c in run.columns" :key="c" class="border-b border-[var(--border)] p-2">{{ c }}</th></tr></thead>
                    <tbody><tr v-for="(row, i) in run.sample" :key="i"><td v-for="(cell, j) in row" :key="j" class="p-2">{{ cell }}</td></tr></tbody>
                </table>
            </div>
            <div class="flex max-w-xl flex-col gap-3">
                <UiInput v-model="saveAs" :label="t('imports.saveAs')" :hint="t('imports.saveAsHint')" data-test="save-as" />
                <div class="flex gap-2">
                    <UiButton @click="step = 'file'">{{ t('imports.back') }}</UiButton>
                    <UiButton variant="primary" :disabled="!canMap" data-test="to-dry" @click="saveMapping">{{ t('imports.next') }}</UiButton>
                </div>
            </div>
        </div>

        <!-- 3 Probelauf, 4 Import -->
        <div v-else-if="run" :data-test="step === 'dry' ? 'step-dry' : 'step-run'">
            <p class="mt-0">{{ step === 'dry' ? t('imports.dryHint') : t('imports.runHint', { rows: run.total_rows }) }}</p>

            <div v-if="running" class="mb-4" data-test="running">
                <div role="progressbar" :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100" class="mb-1 h-3 w-full max-w-xl overflow-hidden rounded bg-[var(--border)]"><div class="h-full bg-[var(--accent)]" :style="{ width: `${percent}%` }" /></div>
                <p class="my-1 text-sm" aria-live="polite">{{ t('imports.progress', { done: run.processed, total: run.total_rows }) }}</p>
                <UiButton data-test="cancel" @click="cancel">{{ t('imports.cancel') }}</UiButton>
            </div>

            <div v-else-if="run.status === 'failed' || run.status === 'cancelled'" role="alert" class="mb-4" data-test="stopped">
                {{ run.status === 'cancelled' ? t('imports.cancelled', { done: run.processed }) : (run.error ?? t('imports.runFailed')) }}
            </div>

            <div v-if="!running && (run.last_mode === (step === 'dry' ? 'dry' : 'real')) && run.status !== 'uploaded'" class="mb-4" data-test="result">
                <p class="my-1"><UiPill :tone="run.failed_count === 0 ? 'ok' : 'soon'">{{ step === 'dry' ? t('imports.dryResult', { ok: run.created_count, failed: run.failed_count }) : t('imports.runResult', { ok: run.created_count, failed: run.failed_count }) }}</UiPill></p>
                <ul v-if="run.error_sample.length" class="m-0 mt-2 max-h-64 list-none overflow-auto p-0" data-test="errors">
                    <li v-for="e in run.error_sample" :key="e.line">{{ t('imports.line', { n: e.line }) }}: {{ e.messages.join(' · ') }}</li>
                </ul>
                <p v-if="run.failed_count > run.error_sample.length" class="text-sm text-[var(--muted)]">{{ t('imports.moreErrors') }}</p>
                <UiButton v-if="run.has_report && run.failed_count > 0" data-test="report" @click="downloadReport">{{ t('imports.report') }}</UiButton>
            </div>

            <div v-if="step === 'dry'" class="flex gap-2">
                <UiButton :disabled="running || busy" @click="step = 'mapping'">{{ t('imports.back') }}</UiButton>
                <UiButton variant="primary" :disabled="running || busy" data-test="start-dry" @click="start(true)">{{ t('imports.startDry') }}</UiButton>
                <UiButton :disabled="running || busy || run.status === 'uploaded'" data-test="to-run" @click="step = 'run'">{{ t('imports.next') }}</UiButton>
            </div>
            <div v-else class="flex flex-col gap-3">
                <label v-if="run.status !== 'done'" class="flex items-center gap-2"><input v-model="confirmed" type="checkbox" data-test="confirm" /> {{ t('imports.confirm') }}</label>
                <div class="flex gap-2">
                    <UiButton :disabled="running || busy" @click="step = 'dry'">{{ t('imports.back') }}</UiButton>
                    <UiButton v-if="run.status !== 'done'" variant="primary" :disabled="running || busy || !confirmed" data-test="start-run" @click="start(false)">{{ t('imports.startRun') }}</UiButton>
                    <UiButton v-else variant="primary" data-test="to-devices" @click="router.push({ name: 'devices' })">{{ t('imports.toDevices') }}</UiButton>
                </div>
            </div>
        </div>
    </section>
</template>

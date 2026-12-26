<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';
import { api, ApiError, apiUpload } from '../../api/client';
import { clearDraft, loadDraft, saveDraft } from '../../composables/draft';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import ReportPdfButton from '../../components/app/ReportPdfButton.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiCheckbox from '../../components/ui/UiCheckbox.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';
import type { ChecklistItem } from '../../components/checklists/ChecklistPreview.vue';

interface Task {
    id: string; kind: 'maintenance' | 'inspection'; title: string; status: string; due_on: string | null; device_id: string; overdue: boolean; checklist_items?: ChecklistItem[];
    completed_on: string | null; result: string | null; has_deviations: boolean; instrument_warnings: number; block_recommended: boolean;
}
interface Finding { severity: string; description: string; follow_up: boolean }
interface Draft { results: Record<string, unknown>; step: number; note: string; completedOn: string; result: string; findings: Finding[]; blockDevice: boolean }

const { t } = useI18n();
const route = useRoute();
const auth = useAuthStore();
const toast = useToastStore();
const id = String(route.params.id);

const task = ref<Task | null>(null);
const loading = ref(true);
const failed = ref(false);
const submitting = ref(false);
const offline = ref(false);
const errors = ref<Record<string, string[]>>({});
const today = new Date().toISOString().slice(0, 10);

const state = reactive<Draft>({ results: {}, step: 0, note: '', completedOn: today, result: '', findings: [], blockDevice: false });
const restored = ref(false);
const uploading = ref<string | null>(null);

const items = computed(() => task.value?.checklist_items ?? []);
const isInspection = computed(() => task.value?.kind === 'inspection');
const open = computed(() => task.value?.status === 'open');
const canPerform = computed(() => open.value && auth.can('maintenance.perform'));
const summaryStep = computed(() => items.value.length);
const onSummary = computed(() => state.step >= summaryStep.value);
const current = computed(() => items.value[state.step] ?? null);

async function load() {
    loading.value = true;
    try {
        task.value = (await api<{ data: Task }>('GET', `/api/v1/maintenance-tasks/${id}`)).data;
        failed.value = false;
        const draft = loadDraft<Draft>(`task.${id}`);
        if (draft && task.value.status === 'open') {
            Object.assign(state, draft);
            restored.value = true;
        }
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

// Jede Eingabe sofort lokal sichern
watch(state, () => { if (canPerform.value) saveDraft(`task.${id}`, { ...state }); }, { deep: true });

function discardDraft() {
    clearDraft(`task.${id}`);
    Object.assign(state, { results: {}, step: 0, note: '', completedOn: today, result: '', findings: [], blockDevice: false });
    restored.value = false;
}

/** Sollwert als Text mit Einheit. */
function target(i: ChecklistItem): string {
    const u = i.unit ? ` ${i.unit}` : '';
    const p: string[] = [];
    if (i.target_nominal != null) p.push(`${i.target_nominal}${u}`);
    if (i.target_min != null && i.target_max != null) p.push(`(${i.target_min} – ${i.target_max}${u})`);
    else if (i.target_min != null) p.push(`(≥ ${i.target_min}${u})`);
    else if (i.target_max != null) p.push(`(≤ ${i.target_max}${u})`);
    return p.join(' ');
}
function outOfRange(i: ChecklistItem): boolean {
    const v = state.results[i.key];
    if (v === undefined || v === '' || v === null || Number.isNaN(Number(v))) return false;
    return (i.target_min != null && Number(v) < i.target_min) || (i.target_max != null && Number(v) > i.target_max);
}
function filled(i: ChecklistItem): boolean {
    const v = state.results[i.key];
    return v !== undefined && v !== null && v !== '';
}
const stepOk = computed(() => !current.value || !current.value.required || filled(current.value));
const missing = computed(() => items.value.filter((i) => i.required && !filled(i)));
const deviations = computed(() => items.value.filter(outOfRange));
const summaryOk = computed(() => missing.value.length === 0 && state.completedOn !== '' && (!isInspection.value || state.result !== ''));

function setResult(i: ChecklistItem, v: unknown) {
    if (i.type === 'measurement') state.results[i.key] = v === '' ? '' : Number(v);
    else state.results[i.key] = v;
}

async function upload(i: ChecklistItem, ev: Event) {
    const file = (ev.target as HTMLInputElement).files?.[0];
    if (!file || !task.value) return;
    uploading.value = i.key;
    try {
        const fd = new FormData();
        fd.append('device_id', task.value.device_id);
        fd.append('file', file);
        fd.append('title', `${task.value.title}: ${i.label}`);
        fd.append('document_type', 'photo');
        const res = await apiUpload<{ data: { id: string } }>('/api/v1/documents', fd);
        state.results[i.key] = res.data.id;
    } catch {
        toast.push(t('taskRun.photoFailed'), 'error');
    } finally {
        uploading.value = null;
    }
}

function addFinding() { state.findings.push({ severity: 'minor', description: '', follow_up: false }); }

async function submit() {
    if (!task.value || submitting.value) return;
    submitting.value = true;
    errors.value = {};
    offline.value = false;
    const results: Record<string, unknown> = {};
    for (const [k, v] of Object.entries(state.results)) if (v !== '' && v !== undefined && v !== null) results[k] = v;
    const body: Record<string, unknown> = { completed_on: state.completedOn, results, note: state.note || null };
    let path = `/api/v1/maintenance-tasks/${id}/complete`;
    if (isInspection.value) {
        path = `/api/v1/inspection-tasks/${id}/complete`;
        body.result = state.result;
        body.findings = state.result === 'passed' ? [] : state.findings.filter((f) => f.description.trim() !== '');
        if (state.blockDevice) body.block_device = true;
    }
    try {
        const res = await api<{ data: Task }>('POST', path, body);
        task.value = { ...res.data, checklist_items: task.value.checklist_items };
        clearDraft(`task.${id}`);
        toast.push(t('taskRun.done'), 'ok');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) {
            errors.value = e.errors;
        } else if (e instanceof ApiError) {
            toast.push(e.message, 'error');
        } else {
            // Verbindungsabbruch: der Entwurf bleibt lokal gesichert
            offline.value = true;
        }
    } finally {
        submitting.value = false;
    }
}

const resultOptions = computed(() => ['passed', 'passed_with_findings', 'failed'].map((r) => ({ value: r, label: t(`taskRun.results.${r}`) })));
const severityOptions = computed(() => ['minor', 'major', 'critical'].map((s) => ({ value: s, label: t(`taskRun.severity.${s}`) })));
const firstError = computed(() => Object.values(errors.value).flat()[0] ?? null);
</script>

<template>
    <div class="mx-auto flex max-w-2xl flex-col gap-4" data-test="task-run">
        <UiPageHeader :title="task?.title ?? t('taskRun.title')" :subtitle="task ? (isInspection ? t('taskRun.kindInspection') : t('taskRun.kindMaintenance')) : undefined" />
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <UiEmptyState v-else-if="failed || !task" :title="t('taskRun.loadFailed')" :text="t('taskRun.loadFailedText')" />

        <template v-else>
            <UiCard>
                <div class="flex flex-wrap items-center gap-2">
                    <UiPill :tone="task.status === 'done' ? 'ok' : task.overdue ? 'over' : 'na'" data-test="status">{{ t(`taskRun.status.${task.status}`) }}</UiPill>
                    <span v-if="task.due_on">{{ t('taskRun.dueOn', { date: task.due_on }) }}</span>
                    <UiPill v-if="task.instrument_warnings > 0" tone="soon" data-test="instrument-warning">{{ t('taskRun.instrumentWarning', { n: task.instrument_warnings }) }}</UiPill>
                </div>
            </UiCard>

            <!-- Abgeschlossen: nur Anzeige -->
            <UiCard v-if="task.status !== 'open'" data-test="finished">
                <p>{{ t('taskRun.completedOn', { date: task.completed_on ?? '–' }) }}</p>
                <p v-if="task.result" data-test="finished-result">{{ t('taskRun.resultLabel') }}: {{ t(`taskRun.results.${task.result}`) }}</p>
                <p v-if="task.has_deviations" class="font-medium">{{ t('taskRun.hasDeviations') }}</p>
                <p v-if="task.block_recommended" class="font-medium" data-test="block-recommended">{{ t('taskRun.blockRecommended') }}</p>
                <ReportPdfButton v-if="task.status === 'done' && auth.can('maintenance.perform')" :device-id="task.device_id" :report-type="task.kind === 'inspection' ? 'inspection_report' : 'maintenance_report'" :subject-id="task.id" />
            </UiCard>

            <UiEmptyState v-else-if="!canPerform" :title="t('taskRun.readOnly')" :text="t('taskRun.readOnlyText')" />

            <template v-else>
                <UiCard v-if="restored" data-test="restored">
                    <p>{{ t('taskRun.restored') }}</p>
                    <UiButton variant="ghost" data-test="discard-draft" @click="discardDraft">{{ t('taskRun.discardDraft') }}</UiButton>
                </UiCard>
                <p v-if="offline" role="alert" class="rounded-lg border border-[var(--border)] p-3 font-medium" data-test="offline">{{ t('taskRun.offline') }}</p>

                <!-- Schritt je Checklistenpunkt -->
                <UiCard v-if="!onSummary && current" data-test="step">
                    <p class="text-sm text-[var(--muted)]" data-test="progress">{{ t('taskRun.stepOf', { n: state.step + 1, total: items.length }) }}</p>
                    <h2 class="mt-1 text-lg font-semibold">{{ current.label }}<span v-if="current.required" :title="t('checklists.required')"> *</span></h2>
                    <p v-if="current.help_text" class="text-sm text-[var(--muted)]">{{ current.help_text }}</p>

                    <div v-if="current.type === 'yes_no'" class="mt-4 grid grid-cols-2 gap-3">
                        <UiButton :variant="state.results[current.key] === true ? 'primary' : 'secondary'" class="min-h-14 text-lg" data-test="yes" @click="setResult(current, true)">{{ t('checklists.yes') }}</UiButton>
                        <UiButton :variant="state.results[current.key] === false ? 'primary' : 'secondary'" class="min-h-14 text-lg" data-test="no" @click="setResult(current, false)">{{ t('checklists.no') }}</UiButton>
                    </div>
                    <div v-else-if="current.type === 'measurement'" class="mt-4">
                        <UiInput :model-value="String(state.results[current.key] ?? '')" type="number" :label="`${t('taskRun.measured')}${current.unit ? ` (${current.unit})` : ''}`" :required="current.required" data-test="measure" @update:model-value="setResult(current, $event)" />
                        <p class="text-sm text-[var(--muted)]" data-test="target">{{ t('checklists.target') }}: {{ target(current) }} · {{ t('checklists.source') }}: {{ current.source_text }}</p>
                        <p v-if="outOfRange(current)" role="alert" class="mt-2 font-medium" data-test="out-of-range">{{ t('taskRun.outOfRange') }}</p>
                    </div>
                    <div v-else-if="current.type === 'text'" class="mt-4">
                        <UiTextarea :model-value="String(state.results[current.key] ?? '')" :label="t('taskRun.entry')" :rows="4" @update:model-value="setResult(current, $event)" />
                    </div>
                    <div v-else class="mt-4">
                        <template v-if="auth.can('documents.manage')">
                            <label class="ui-label" for="photo">{{ t('taskRun.photo') }}</label>
                            <input id="photo" class="ui-control min-h-12 w-full" type="file" accept="image/*" capture="environment" data-test="photo" @change="upload(current, $event)">
                            <p v-if="uploading === current.key" role="status">{{ t('taskRun.uploading') }}</p>
                            <p v-else-if="state.results[current.key]" data-test="photo-done">{{ t('taskRun.photoSaved') }}</p>
                        </template>
                        <p v-else class="text-sm text-[var(--muted)]">{{ t('taskRun.photoNoRight') }}</p>
                    </div>

                    <div class="mt-6 grid grid-cols-2 gap-3">
                        <UiButton variant="secondary" class="min-h-12" :disabled="state.step === 0" data-test="back" @click="state.step--">{{ t('taskRun.back') }}</UiButton>
                        <UiButton class="min-h-12" :disabled="!stepOk" data-test="next" @click="state.step++">{{ state.step + 1 === items.length ? t('taskRun.toSummary') : t('taskRun.next') }}</UiButton>
                    </div>
                </UiCard>

                <!-- Zusammenfassung und Abschluss -->
                <UiCard v-else data-test="summary">
                    <h2 class="text-lg font-semibold">{{ t('taskRun.summary') }}</h2>
                    <p v-if="items.length === 0" class="text-sm text-[var(--muted)]">{{ t('taskRun.noChecklist') }}</p>
                    <ul class="my-3 flex flex-col gap-1">
                        <li v-for="i in items" :key="i.key" class="flex justify-between gap-3" data-test="summary-item">
                            <span>{{ i.label }}</span>
                            <span :class="outOfRange(i) ? 'font-semibold' : ''">{{ filled(i) ? (i.type === 'yes_no' ? (state.results[i.key] ? t('checklists.yes') : t('checklists.no')) : i.type === 'photo' ? t('taskRun.photoSaved') : `${state.results[i.key]}${i.unit ? ` ${i.unit}` : ''}`) : '–' }}</span>
                        </li>
                    </ul>
                    <p v-if="missing.length" role="alert" class="font-medium" data-test="missing">{{ t('taskRun.missing', { n: missing.length }) }}</p>
                    <p v-if="deviations.length" class="font-medium" data-test="deviations">{{ t('taskRun.deviations', { n: deviations.length }) }}</p>

                    <UiInput v-model="state.completedOn" type="date" :label="t('taskRun.completedOnLabel')" required />
                    <template v-if="isInspection">
                        <UiSelect v-model="state.result" :label="t('taskRun.resultLabel')" :options="[{ value: '', label: '–' }, ...resultOptions]" data-test="result" />
                        <div v-if="state.result && state.result !== 'passed'" class="mt-3 flex flex-col gap-3" data-test="findings">
                            <div v-for="(f, n) in state.findings" :key="n" class="rounded-lg border border-[var(--border)] p-3" data-test="finding">
                                <UiSelect v-model="f.severity" :label="t('taskRun.severityLabel')" :options="severityOptions" />
                                <UiTextarea v-model="f.description" :label="t('taskRun.findingText')" :rows="2" />
                                <UiCheckbox v-model="f.follow_up" :label="t('taskRun.followUp')" />
                                <UiButton variant="ghost" @click="state.findings.splice(n, 1)">{{ t('taskRun.removeFinding') }}</UiButton>
                            </div>
                            <UiButton variant="secondary" class="min-h-12" data-test="add-finding" @click="addFinding">{{ t('taskRun.addFinding') }}</UiButton>
                        </div>
                        <UiCheckbox v-if="state.result === 'failed' && auth.can('devices.manage')" v-model="state.blockDevice" :label="t('taskRun.blockDevice')" data-test="block" />
                    </template>
                    <UiTextarea v-model="state.note" :label="t('taskRun.note')" :rows="3" />

                    <p v-if="firstError" role="alert" class="mt-2 font-medium" data-test="error">{{ firstError }}</p>
                    <div class="mt-4 grid grid-cols-2 gap-3">
                        <UiButton v-if="items.length" variant="secondary" class="min-h-12" data-test="back" @click="state.step = items.length - 1">{{ t('taskRun.back') }}</UiButton>
                        <UiButton class="min-h-12" :disabled="!summaryOk || submitting" data-test="submit" @click="submit">{{ t('taskRun.complete') }}</UiButton>
                    </div>
                </UiCard>
            </template>
        </template>
    </div>
</template>

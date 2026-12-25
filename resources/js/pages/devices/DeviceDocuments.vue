<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError, apiUpload, fetchBlob } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';

interface Version {
    id: string; version_no: number; original_name: string; mime: string; size: number; scan_status: 'pending' | 'clean' | 'infected' | 'error'; scan_detail: string | null;
    downloadable: boolean; previewable: boolean; note: string | null; uploaded_by_name: string | null; created_at: string;
}
interface Doc {
    id: string; title: string; document_type: string; visibility: 'internal' | 'customer_visible'; created_at: string;
    current_version: Version | null; pending_version: Version | null; versions: Version[];
}

const props = defineProps<{ deviceId: string; editable: boolean }>();
const { t, locale } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

const TYPES = ['manual', 'certificate', 'report', 'invoice', 'delivery_note', 'photo', 'other'];
const docs = ref<Doc[]>([]);
const loading = ref(true);
const failed = ref(false);
const expanded = ref<string | null>(null);
const canManage = computed(() => props.editable && auth.can('documents.manage'));
const canInternal = computed(() => auth.can('content.view_internal'));

async function load(silent = false) {
    if (!silent) loading.value = true;
    try {
        docs.value = (await api<{ data: Doc[] }>('GET', `/api/v1/documents?device_id=${props.deviceId}`)).data;
        failed.value = false;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
    schedulePoll();
}

// Solange eine Fassung noch geprüft wird, regelmäßig nachladen (höchstens 30 Versuche)
let timer: ReturnType<typeof setTimeout> | undefined;
let polls = 0;
function schedulePoll() {
    clearTimeout(timer);
    const open = docs.value.some((d) => [d.current_version, d.pending_version, ...d.versions].some((v) => v?.scan_status === 'pending'));
    if (open && polls < 30) {
        polls++;
        timer = setTimeout(() => void load(true), 4000);
    } else if (!open) {
        polls = 0;
    }
}
onMounted(() => void load());
onBeforeUnmount(() => clearTimeout(timer));

// ---- Upload (neues Dokument oder neue Fassung)
const dialog = ref<null | 'new' | 'version' | 'edit'>(null);
const target = ref<Doc | null>(null);
const form = reactive({ title: '', document_type: 'manual', visibility: 'customer_visible', note: '' });
const file = ref<File | null>(null);
const progress = ref<number | null>(null);
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
const busy = ref(false);

function open(mode: 'new' | 'version' | 'edit', doc: Doc | null = null) {
    dialog.value = mode;
    target.value = doc;
    file.value = null;
    progress.value = null;
    errors.value = {};
    Object.assign(form, { title: doc?.title ?? '', document_type: doc?.document_type ?? 'manual', visibility: doc?.visibility ?? (canInternal.value ? 'internal' : 'customer_visible'), note: '' });
}
function pick(e: Event) {
    const f = (e.target as HTMLInputElement).files?.[0] ?? null;
    file.value = f;
    if (f && dialog.value === 'new' && !form.title.trim()) form.title = f.name.replace(/\.[^.]+$/, '');
}
const canSubmit = computed(() => !busy.value && (dialog.value === 'edit' ? form.title.trim() !== '' : file.value !== null && (dialog.value === 'version' || form.title.trim() !== '')));

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        if (dialog.value === 'edit' && target.value) {
            await api('PATCH', `/api/v1/documents/${target.value.id}`, { title: form.title, document_type: form.document_type, ...(canInternal.value ? { visibility: form.visibility } : {}) });
        } else {
            const fd = new FormData();
            fd.append('file', file.value as File);
            if (form.note.trim()) fd.append('note', form.note.trim());
            if (dialog.value === 'new') {
                fd.append('device_id', props.deviceId);
                fd.append('title', form.title.trim());
                fd.append('document_type', form.document_type);
                if (canInternal.value) fd.append('visibility', form.visibility);
                await apiUpload('/api/v1/documents', fd, (p) => (progress.value = p));
            } else if (target.value) {
                fd.append('document_id', target.value.id);
                await apiUpload('/api/v1/document-versions', fd, (p) => (progress.value = p));
            }
        }
        dialog.value = null;
        toast.push(t('documents.saved'), 'ok');
        polls = 0;
        await load(true);
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(e instanceof ApiError && e.status === 413 ? t('documents.tooLarge') : t('documents.uploadFailed'), 'error');
    } finally {
        busy.value = false;
        progress.value = null;
    }
}

// ---- Abruf und Vorschau (immer über die berechtigte Route)
const preview = ref<{ url: string; name: string } | null>(null);
async function download(v: Version) {
    try {
        const blob = await fetchBlob(`/api/v1/document-versions/${v.id}/download`);
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = v.original_name;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    } catch (e) {
        toast.push(e instanceof ApiError && e.status === 423 ? t('documents.notReady') : t('documents.downloadFailed'), 'error');
    }
}
async function show(v: Version) {
    try {
        const blob = await fetchBlob(`/api/v1/document-versions/${v.id}/download?inline=1`);
        const url = URL.createObjectURL(blob);
        if (v.mime === 'application/pdf') {
            window.open(url, '_blank', 'noopener');
            setTimeout(() => URL.revokeObjectURL(url), 60000);
        } else {
            preview.value = { url, name: v.original_name };
        }
    } catch {
        toast.push(t('documents.downloadFailed'), 'error');
    }
}
function closePreview() {
    if (preview.value) URL.revokeObjectURL(preview.value.url);
    preview.value = null;
}

const size = (n: number) => (n >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);
const fmt = (iso: string) => new Date(iso).toLocaleDateString(String(locale.value));
const scanTone = (s: Version['scan_status']) => (s === 'clean' ? 'ok' : s === 'pending' ? 'soon' : 'over');
</script>

<template>
    <div data-test="documents">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <UiButton v-if="canManage" variant="primary" data-test="doc-new" @click="open('new')">{{ t('documents.upload') }}</UiButton>
            <UiButton data-test="doc-refresh" @click="load()">{{ t('documents.refresh') }}</UiButton>
        </div>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('documents.loadFailed') }}</span><UiButton @click="load()">{{ t('common.retry') }}</UiButton></div>
        <UiEmptyState v-else-if="docs.length === 0" :title="t('documents.none')" :text="canManage ? t('documents.noneHint') : ''" data-test="doc-empty" />

        <ul v-else class="m-0 flex list-none flex-col gap-3 p-0" data-test="doc-list">
            <li v-for="d in docs" :key="d.id" class="rounded border border-[var(--border)] p-3" :data-test="`doc-${d.id}`">
                <div class="flex flex-wrap items-center gap-2">
                    <strong>{{ d.title }}</strong>
                    <UiPill tone="svc">{{ t(`documents.types.${d.document_type}`) }}</UiPill>
                    <UiPill v-if="canInternal" :tone="d.visibility === 'internal' ? 'lock' : 'ok'">{{ t(`documents.visibility.${d.visibility}`) }}</UiPill>
                    <span class="ml-auto flex flex-wrap gap-2">
                        <UiButton v-if="d.current_version?.previewable" data-test="doc-preview" @click="show(d.current_version!)">{{ t('documents.preview') }}</UiButton>
                        <UiButton v-if="d.current_version" data-test="doc-download" @click="download(d.current_version!)">{{ t('documents.download') }}</UiButton>
                        <UiButton v-if="canManage" data-test="doc-version" @click="open('version', d)">{{ t('documents.newVersion') }}</UiButton>
                        <UiButton v-if="canManage" data-test="doc-edit" @click="open('edit', d)">{{ t('documents.edit') }}</UiButton>
                    </span>
                </div>
                <p v-if="d.current_version" class="my-1 text-sm text-[var(--muted)]">
                    {{ d.current_version.original_name }} · {{ size(d.current_version.size) }} · {{ t('documents.version', { n: d.current_version.version_no }) }} · {{ fmt(d.current_version.created_at) }}
                </p>
                <p v-if="d.pending_version" class="my-1 flex flex-wrap items-center gap-2 text-sm" data-test="doc-pending">
                    <UiPill :tone="scanTone(d.pending_version.scan_status)">{{ t(`documents.scan.${d.pending_version.scan_status}`) }}</UiPill>
                    <span>{{ t('documents.version', { n: d.pending_version.version_no }) }} · {{ d.pending_version.original_name }}</span>
                    <span v-if="d.pending_version.scan_status === 'infected'" role="alert" class="text-[var(--danger)]">{{ t('documents.infected') }}</span>
                    <span v-else-if="d.pending_version.scan_status === 'error'" class="text-[var(--muted)]">{{ t('documents.scanError') }}</span>
                </p>
                <UiButton v-if="d.versions.length > 1" data-test="doc-versions" @click="expanded = expanded === d.id ? null : d.id">{{ t('documents.versions', { n: d.versions.length }) }}</UiButton>
                <ul v-if="expanded === d.id" class="m-0 mt-2 list-none p-0" data-test="doc-version-list">
                    <li v-for="v in d.versions" :key="v.id" class="flex flex-wrap items-center gap-2 py-1">
                        <span>{{ t('documents.version', { n: v.version_no }) }} · {{ v.original_name }} · {{ size(v.size) }} · {{ fmt(v.created_at) }} · {{ v.uploaded_by_name ?? '' }}</span>
                        <UiPill :tone="scanTone(v.scan_status)">{{ t(`documents.scan.${v.scan_status}`) }}</UiPill>
                        <span v-if="v.note" class="text-[var(--muted)]">{{ v.note }}</span>
                        <UiButton v-if="v.downloadable" class="ml-auto" @click="download(v)">{{ t('documents.download') }}</UiButton>
                    </li>
                </ul>
            </li>
        </ul>

        <UiDialog :open="dialog !== null" :title="dialog === 'new' ? t('documents.upload') : dialog === 'version' ? t('documents.newVersion') : t('documents.edit')" @close="busy ? undefined : (dialog = null)">
            <div class="flex flex-col gap-4">
                <label v-if="dialog !== 'edit'" class="flex flex-col gap-1">
                    <span class="text-sm font-semibold">{{ t('documents.file') }}</span>
                    <input type="file" data-test="doc-file" :disabled="busy" accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.docx,.xlsx" @change="pick" />
                    <span class="text-sm text-[var(--muted)]">{{ t('documents.fileHint') }}</span>
                    <span v-if="err('file')" role="alert" class="text-sm text-[var(--danger)]" data-test="doc-file-error">{{ err('file') }}</span>
                </label>
                <template v-if="dialog !== 'version'">
                    <UiInput v-model="form.title" :label="t('documents.title')" :error="err('title')" data-test="doc-title" />
                    <UiSelect v-model="form.document_type" :label="t('documents.type')" :options="TYPES.map((x) => ({ value: x, label: t(`documents.types.${x}`) }))" data-test="doc-type" />
                    <UiSelect v-if="canInternal" v-model="form.visibility" :label="t('documents.visibilityLabel')" :options="['internal', 'customer_visible'].map((x) => ({ value: x, label: t(`documents.visibility.${x}`) }))" data-test="doc-visibility" />
                </template>
                <UiInput v-if="dialog !== 'edit'" v-model="form.note" :label="t('documents.note')" data-test="doc-note" />
                <div v-if="progress !== null" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" class="h-2 w-full overflow-hidden rounded bg-[var(--border)]" data-test="doc-progress">
                    <div class="h-full bg-[var(--accent)]" :style="{ width: `${progress}%` }" />
                </div>
            </div>
            <template #footer>
                <UiButton :disabled="busy" @click="dialog = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!canSubmit" data-test="doc-submit" @click="submit">{{ dialog === 'edit' ? t('common.save') : t('documents.uploadStart') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="preview !== null" :title="preview?.name ?? ''" @close="closePreview">
            <img v-if="preview" :src="preview.url" :alt="preview.name" class="max-h-[70vh] max-w-full" data-test="doc-image" />
            <template #footer><UiButton @click="closePreview">{{ t('common.close') }}</UiButton></template>
        </UiDialog>
    </div>
</template>

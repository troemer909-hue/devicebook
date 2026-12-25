<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import DynamicFieldForm, { type FieldDef, type FieldValues, type GroupDef } from '../../components/catalog/DynamicFieldForm.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';

interface Doc { id: string; kind: string; title: string; reference: string | null; language: string | null; version_label: string | null }
interface Variant { id: string; name: string; article_number: string | null }
interface RevSummary { id: string; revision: number; status: string }
interface Model { id: string; name: string; article_number: string | null; is_global: boolean; editable: boolean; variants: Variant[]; revisions: RevSummary[] }
interface Revision {
    id: string; revision: number; status: string; device_type_version_id: string | null; valid_from: string | null; valid_until: string | null; serial_from: string | null; serial_to: string | null;
    scope_note: string | null; technical_data: FieldValues; source: string | null; notes: string | null; approved_by: string | null; documents: Doc[];
}
interface TypeVersion { fields: FieldDef[]; groups: GroupDef[] }

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToastStore();

const model = ref<Model | null>(null);
const revision = ref<Revision | null>(null);
const typeVersion = ref<TypeVersion | null>(null);
const failed = ref(false);
const errors = ref<Record<string, string[]>>({});
const form = reactive({ valid_from: '', valid_until: '', serial_from: '', serial_to: '', scope_note: '', source: '', notes: '' });
const data = ref<FieldValues>({});
const err = (f: string) => errors.value[f]?.[0];

const canManage = computed(() => auth.can('catalog.manage'));
const editable = computed(() => canManage.value && !!model.value?.editable);
const isDraft = computed(() => revision.value?.status === 'draft');
const hasDraft = computed(() => model.value?.revisions.some((r) => r.status === 'draft') ?? false);
const revisionOptions = computed(() => [...(model.value?.revisions ?? [])].sort((a, b) => b.revision - a.revision).map((r) => ({ value: r.id, label: t('catalog.revisionLabel', { n: r.revision, status: t(`deviceTypes.status.${r.status}`) }) })));
const tone = (s: string) => (s === 'approved' ? 'ok' : s === 'draft' ? 'soon' : 'na');

function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function loadRevision(id: string) {
    const r = (await api<{ data: Revision }>('GET', `/api/v1/catalog/model-revisions/${id}`)).data;
    revision.value = r;
    Object.assign(form, { valid_from: r.valid_from ?? '', valid_until: r.valid_until ?? '', serial_from: r.serial_from ?? '', serial_to: r.serial_to ?? '', scope_note: r.scope_note ?? '', source: r.source ?? '', notes: r.notes ?? '' });
    data.value = { ...(r.technical_data ?? {}) };
    errors.value = {};
    typeVersion.value = r.device_type_version_id ? (await api<{ data: TypeVersion }>('GET', `/api/v1/catalog/device-type-versions/${r.device_type_version_id}`)).data : null;
}
async function load(selectId?: string) {
    try {
        model.value = (await api<{ data: Model }>('GET', `/api/v1/catalog/models/${route.params.id}`)).data;
        const sorted = [...model.value.revisions].sort((a, b) => b.revision - a.revision);
        const pick = selectId ?? (revision.value && sorted.some((r) => r.id === revision.value!.id) ? revision.value.id : (sorted.find((r) => r.status === 'draft') ?? sorted[0])?.id);
        if (pick) await loadRevision(pick);
    } catch {
        failed.value = true;
    }
}
onMounted(() => load());

async function run(action: () => Promise<unknown>, ok: string, selectId?: string) {
    errors.value = {};
    try {
        await action();
        toast.push(t(ok), 'ok');
        await load(selectId);
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) {
            errors.value = e.errors;
            toast.push(messageFor(e), 'error');
        } else toast.push(messageFor(e), 'error');
    }
}
const nul = (v: string) => v.trim() || null;
const saveRevision = () => run(() => api('PATCH', `/api/v1/catalog/model-revisions/${revision.value!.id}`, {
    valid_from: nul(form.valid_from), valid_until: nul(form.valid_until), serial_from: nul(form.serial_from), serial_to: nul(form.serial_to),
    scope_note: nul(form.scope_note), source: nul(form.source), notes: nul(form.notes), technical_data: data.value,
}), 'catalog.revisionSaved');
const approve = () => run(() => api('POST', `/api/v1/catalog/model-revisions/${revision.value!.id}/approve`), 'catalog.revisionApproved');
const withdraw = () => run(() => api('POST', `/api/v1/catalog/model-revisions/${revision.value!.id}/withdraw`), 'catalog.revisionWithdrawn');
async function derive() {
    try {
        const r = (await api<{ data: { id: string } }>('POST', `/api/v1/catalog/models/${model.value!.id}/revisions`)).data;
        toast.push(t('catalog.revisionDerived'), 'ok');
        await load(r.id);
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
async function copy() {
    try {
        const made = (await api<{ data: { id: string } }>('POST', `/api/v1/catalog/models/${model.value!.id}/copy`)).data;
        toast.push(t('catalog.copied'), 'ok');
        await router.push({ name: 'catalog-model', params: { id: made.id } });
        revision.value = null;
        await load();
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}

const variantName = ref('');
const addVariant = async () => {
    await run(() => api('POST', `/api/v1/catalog/models/${model.value!.id}/variants`, { name: variantName.value, content_language: auth.user?.locale }), 'catalog.saved', revision.value?.id);
    variantName.value = '';
};
const removeVariant = (v: Variant) => run(() => api('DELETE', `/api/v1/catalog/model-variants/${v.id}`), 'catalog.deleted', revision.value?.id);

const docDialog = ref(false);
const docForm = reactive({ kind: 'manual', title: '', reference: '' });
const kinds = computed(() => ['manual', 'datasheet', 'service_manual', 'declaration', 'safety', 'other'].map((k) => ({ value: k, label: t(`catalog.docKinds.${k}`) })));
const addDocument = async () => {
    await run(() => api('POST', `/api/v1/catalog/model-revisions/${revision.value!.id}/documents`, { kind: docForm.kind, title: docForm.title, reference: nul(docForm.reference) }), 'catalog.saved', revision.value!.id);
    docDialog.value = false;
};
const removeDocument = (d: Doc) => run(() => api('DELETE', `/api/v1/catalog/model-documents/${d.id}`), 'catalog.deleted', revision.value!.id);
</script>

<template>
    <section>
        <p v-if="failed" role="alert">{{ t('catalog.loadFailed') }}</p>
        <template v-else-if="model">
            <UiPageHeader :title="model.name" :subtitle="model.article_number ?? undefined">
                <template #actions>
                    <UiButton @click="router.push({ name: 'catalog' })">{{ t('deviceTypes.back') }}</UiButton>
                    <UiButton v-if="canManage && model.is_global" variant="primary" data-test="copy" @click="copy">{{ t('deviceTypes.copy') }}</UiButton>
                </template>
            </UiPageHeader>
            <p class="mt-0 text-[var(--muted)]" data-test="scope-hint">
                <UiPill :tone="model.is_global ? 'svc' : 'na'">{{ model.is_global ? t('catalog.global') : t('catalog.own') }}</UiPill>
                {{ model.is_global ? t('deviceTypes.globalHint') : t('deviceTypes.ownHint') }}
            </p>

            <h2>{{ t('catalog.variants') }}</h2>
            <p v-if="model.variants.length === 0" class="text-[var(--muted)]">{{ t('catalog.noVariants') }}</p>
            <ul v-else class="m-0 list-none p-0" data-test="variants">
                <li v-for="v in model.variants" :key="v.id" class="flex items-center gap-3 py-1">
                    <span>{{ v.name }}</span>
                    <UiButton v-if="editable" data-test="remove-variant" @click="removeVariant(v)">{{ t('common.delete') }}</UiButton>
                </li>
            </ul>
            <form v-if="editable" novalidate class="mt-2 flex items-end gap-2" @submit.prevent="addVariant">
                <UiInput v-model="variantName" :label="t('catalog.variantName')" data-test="variant-name" />
                <UiButton type="submit" :disabled="!variantName.trim()" data-test="add-variant">{{ t('common.create') }}</UiButton>
            </form>

            <h2>{{ t('catalog.revisions') }}</h2>
            <div v-if="revision" class="flex flex-col gap-4">
                <div class="flex flex-wrap items-end gap-3">
                    <UiSelect :model-value="revision.id" :label="t('catalog.revision')" :options="revisionOptions" data-test="revision-select" @update:model-value="(v: string) => loadRevision(v)" />
                    <UiPill :tone="tone(revision.status)" data-test="status">{{ t(`deviceTypes.status.${revision.status}`) }}</UiPill>
                    <span v-if="revision.approved_by" class="text-[var(--muted)]">{{ t('deviceTypes.approvedBy', { name: revision.approved_by }) }}</span>
                    <template v-if="editable">
                        <UiButton v-if="isDraft" variant="primary" data-test="approve" @click="approve">{{ t('deviceTypes.approve') }}</UiButton>
                        <UiButton v-if="revision.status !== 'withdrawn'" data-test="withdraw" @click="withdraw">{{ t('deviceTypes.withdraw') }}</UiButton>
                        <UiButton v-if="!hasDraft" data-test="derive" @click="derive">{{ t('catalog.deriveRevision') }}</UiButton>
                    </template>
                </div>
                <p v-if="!isDraft" class="m-0 text-[var(--muted)]" data-test="locked">{{ t('catalog.revisionLockedHint') }}</p>

                <fieldset :disabled="!(editable && isDraft)" class="m-0 flex flex-col gap-4 border-0 p-0">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <UiInput v-model="form.valid_from" type="date" :label="t('catalog.validFrom')" :error="err('valid_from')" data-test="valid-from" />
                        <UiInput v-model="form.valid_until" type="date" :label="t('catalog.validUntil')" :error="err('valid_until')" data-test="valid-until" />
                        <UiInput v-model="form.serial_from" :label="t('catalog.serialFrom')" />
                        <UiInput v-model="form.serial_to" :label="t('catalog.serialTo')" />
                    </div>
                    <UiTextarea v-model="form.scope_note" :label="t('catalog.scopeNote')" :rows="2" />
                    <UiInput v-model="form.source" :label="t('deviceTypes.source')" />
                    <UiTextarea v-model="form.notes" :label="t('deviceTypes.notes')" :rows="2" />
                    <template v-if="typeVersion">
                        <h3>{{ t('catalog.technicalData') }}</h3>
                        <DynamicFieldForm v-model="data" :fields="typeVersion.fields" :groups="typeVersion.groups" :errors="Object.fromEntries(Object.entries(errors).map(([k, v]) => [k.replace(/^technical_data\./, 'values.'), v]))" />
                    </template>
                    <p v-else class="m-0 text-[var(--muted)]">{{ t('catalog.noTypeVersion') }}</p>
                    <p v-if="err('device_type_version_id')" role="alert" class="m-0 text-[var(--danger)]">{{ err('device_type_version_id') }}</p>
                    <div v-if="editable && isDraft"><UiButton variant="primary" data-test="save-revision" @click="saveRevision">{{ t('common.save') }}</UiButton></div>
                </fieldset>

                <h3>{{ t('catalog.documents') }}</h3>
                <p v-if="revision.documents.length === 0" class="m-0 text-[var(--muted)]">{{ t('catalog.noDocuments') }}</p>
                <ul v-else class="m-0 list-none p-0" data-test="documents">
                    <li v-for="d in revision.documents" :key="d.id" class="flex items-center gap-3 py-1">
                        <span>{{ t(`catalog.docKinds.${d.kind}`) }}: {{ d.title }}<template v-if="d.reference"> ({{ d.reference }})</template></span>
                        <UiButton v-if="editable && isDraft" data-test="remove-document" @click="removeDocument(d)">{{ t('common.delete') }}</UiButton>
                    </li>
                </ul>
                <div v-if="editable && isDraft"><UiButton data-test="add-document" @click="docDialog = true">{{ t('catalog.addDocument') }}</UiButton></div>
            </div>
        </template>

        <UiDialog :open="docDialog" :title="t('catalog.addDocument')" @close="docDialog = false">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="addDocument">
                <UiSelect v-model="docForm.kind" :label="t('catalog.docKind')" :options="kinds" data-test="doc-kind" />
                <UiInput v-model="docForm.title" :label="t('catalog.docTitle')" data-test="doc-title" />
                <UiInput v-model="docForm.reference" :label="t('catalog.docReference')" />
            </form>
            <template #footer>
                <UiButton @click="docDialog = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!docForm.title.trim()" data-test="save-document" @click="addDocument">{{ t('common.create') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

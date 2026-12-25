<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import DynamicFieldForm, { type FieldDef, type FieldValues, type GroupDef } from '../../components/catalog/DynamicFieldForm.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCheckbox from '../../components/ui/UiCheckbox.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTabs from '../../components/ui/UiTabs.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';

interface VersionSummary { id: string; version: number; status: string }
interface DType { id: string; name: string; is_global: boolean; editable: boolean; versions: VersionSummary[] }
interface Version extends VersionSummary { source: string | null; notes: string | null; approved_by: string | null; approved_at: string | null; is_global: boolean; groups: GroupDef[]; fields: FieldDef[] }

const FIELD_TYPES = ['text', 'integer', 'decimal', 'date', 'select', 'multiselect', 'boolean', 'file', 'image', 'link'];
const RULE_KEYS: Record<string, string[]> = {
    text: ['min_length', 'max_length'], integer: ['min', 'max'], decimal: ['min', 'max', 'decimals'], date: ['min', 'max'], multiselect: ['min_items', 'max_items'],
};

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const route = useRoute();
const router = useRouter();

const type = ref<DType | null>(null);
const version = ref<Version | null>(null);
const loading = ref(true);
const failed = ref(false);
const tab = ref('structure');
const canManage = computed(() => auth.can('catalog.manage'));
const draft = computed(() => version.value?.status === 'draft');
const editable = computed(() => canManage.value && draft.value && !version.value?.is_global);
const hasDraft = computed(() => type.value?.versions.some((v) => v.status === 'draft') ?? false);
const tone = (s: string) => (s === 'approved' ? 'ok' : s === 'draft' ? 'soon' : 'na');
const versionOptions = computed(() => [...(type.value?.versions ?? [])].sort((a, b) => b.version - a.version).map((v) => ({ value: v.id, label: t('deviceTypes.versionLabel', { n: v.version, status: t(`deviceTypes.status.${v.status}`) }) })));
const groups = computed(() => [...(version.value?.groups ?? [])].sort((a, b) => a.sort_order - b.sort_order));
const fieldsOf = (groupId: string | null) => [...(version.value?.fields ?? [])].filter((f) => (groupId ? f.field_group_id === groupId : !f.field_group_id || !groups.value.some((g) => g.id === f.field_group_id))).sort((a, b) => a.sort_order - b.sort_order);

function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function loadVersion(id: string) {
    version.value = (await api<{ data: Version }>('GET', `/api/v1/catalog/device-type-versions/${id}`)).data;
}
async function loadType(selectId?: string) {
    type.value = (await api<{ data: DType }>('GET', `/api/v1/catalog/device-types/${route.params.id}`)).data;
    const sorted = [...type.value.versions].sort((a, b) => b.version - a.version);
    const wanted = selectId ?? version.value?.id;
    const target = sorted.find((v) => v.id === wanted) ?? sorted.find((v) => v.status === 'draft') ?? sorted[0];
    if (target) await loadVersion(target.id);
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        await loadType();
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

/** Führt eine Änderung aus, meldet Fehler und lädt danach neu. */
async function run(action: () => Promise<unknown>, ok?: string, reload = true): Promise<boolean> {
    try {
        await action();
        if (ok) toast.push(t(ok), 'ok');
        if (reload) await loadType();
        return true;
    } catch (e) {
        toast.push(messageFor(e), 'error');
        return false;
    }
}

// --- Version
const meta = reactive({ source: '', notes: '' });
function syncMeta() {
    Object.assign(meta, { source: version.value?.source ?? '', notes: version.value?.notes ?? '' });
}
async function pick(id: string) {
    await loadVersion(id);
    syncMeta();
}
const saveMeta = () => run(() => api('PATCH', `/api/v1/catalog/device-type-versions/${version.value!.id}`, { source: meta.source || null, notes: meta.notes || null }), 'deviceTypes.versionSaved');
const approve = () => run(() => api('POST', `/api/v1/catalog/device-type-versions/${version.value!.id}/approve`), 'deviceTypes.approved');
const withdraw = () => run(() => api('POST', `/api/v1/catalog/device-type-versions/${version.value!.id}/withdraw`), 'deviceTypes.withdrawn');
async function derive() {
    try {
        const made = (await api<{ data: { id: string } }>('POST', `/api/v1/catalog/device-types/${type.value!.id}/versions`)).data;
        toast.push(t('deviceTypes.derived'), 'ok');
        await loadType(made.id);
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
async function removeDraft() {
    if (await run(() => api('DELETE', `/api/v1/catalog/device-type-versions/${version.value!.id}`), 'deviceTypes.draftDeleted', false)) {
        version.value = null;
        await loadType();
    }
}
const removing = ref(false);
async function removeType() {
    try {
        await api('DELETE', `/api/v1/catalog/device-types/${type.value!.id}`);
        toast.push(t('deviceTypes.deleted'), 'ok');
        await router.push({ name: 'device-types' });
    } catch (e) {
        toast.push(messageFor(e), 'error');
        removing.value = false;
    }
}

// --- Gruppen
const groupName = ref('');
const addGroup = async () => {
    if (await run(() => api('POST', `/api/v1/catalog/device-type-versions/${version.value!.id}/groups`, { name: groupName.value, content_language: auth.user?.locale }))) groupName.value = '';
};
const removeGroup = (g: GroupDef) => run(() => api('DELETE', `/api/v1/catalog/field-groups/${g.id}`));
async function moveGroup(index: number, delta: number) {
    const list = groups.value;
    const other = list[index + delta];
    if (!other) return;
    // Reihenfolge tauschen: sortierte Positionen neu vergeben
    const order = list.map((g) => g.id);
    [order[index], order[index + delta]] = [order[index + delta], order[index]];
    await run(async () => {
        for (const [i, id] of order.entries()) {
            if (list.find((g) => g.id === id)!.sort_order !== i + 1) await api('PATCH', `/api/v1/catalog/field-groups/${id}`, { sort_order: i + 1 });
        }
    });
}

// --- Felder: Reihenfolge per Ziehen oder Pfeiltasten
const dragging = ref<string | null>(null);
async function reorder(sectionFields: FieldDef[], fromId: string, toId: string) {
    const order = sectionFields.map((f) => f.id);
    const from = order.indexOf(fromId);
    const to = order.indexOf(toId);
    if (from < 0 || to < 0 || from === to) return;
    order.splice(to, 0, order.splice(from, 1)[0]);
    await run(async () => {
        for (const [i, id] of order.entries()) {
            if (sectionFields.find((f) => f.id === id)!.sort_order !== i + 1) await api('PATCH', `/api/v1/catalog/field-definitions/${id}`, { sort_order: i + 1 });
        }
    });
}
const moveField = (section: FieldDef[], index: number, delta: number) => section[index + delta] && reorder(section, section[index].id, section[index + delta].id);
async function drop(section: FieldDef[], toId: string) {
    const from = dragging.value;
    dragging.value = null;
    if (from) await reorder(section, from, toId);
}
const removeField = (f: FieldDef) => run(() => api('DELETE', `/api/v1/catalog/field-definitions/${f.id}`), 'deviceTypes.fieldDeleted');

// --- Felddialog
const editing = ref<FieldDef | 'new' | null>(null);
const blank = () => ({
    key: '', type: 'text', label: '', description: '', unit: '', field_group_id: '', required: false, searchable: false, filterable: false, visibility: 'customer_visible',
    optionsText: '', rules: {} as Record<string, string>,
});
const form = reactive(blank());
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
const ruleKeys = computed(() => RULE_KEYS[form.type] ?? []);
const hasOptions = computed(() => form.type === 'select' || form.type === 'multiselect');

function openField(f: FieldDef | 'new', groupId = '') {
    editing.value = f;
    errors.value = {};
    if (f === 'new') {
        Object.assign(form, blank(), { field_group_id: groupId });
        return;
    }
    Object.assign(form, {
        key: f.key, type: f.type, label: f.label, description: f.description ?? '', unit: f.unit ?? '', field_group_id: f.field_group_id ?? '', required: f.required, searchable: f.searchable,
        filterable: f.filterable, visibility: f.visibility, optionsText: (f.options ?? []).map((o) => `${o.value} | ${o.label}`).join('\n'),
        rules: Object.fromEntries(Object.entries(f.rules ?? {}).map(([k, v]) => [k, String(v)])),
    });
}
function parseOptions(text: string) {
    return text.split('\n').map((l) => l.trim()).filter(Boolean).map((line) => {
        const [value, ...rest] = line.split('|');
        const label = rest.join('|').trim();
        return { value: value.trim(), label: label || value.trim() };
    });
}
async function saveField() {
    errors.value = {};
    const rules = Object.fromEntries(ruleKeys.value.filter((k) => form.rules[k] !== undefined && form.rules[k] !== '').map((k) => [k, form.type === 'date' ? form.rules[k] : Number(form.rules[k])]));
    const body: Record<string, unknown> = {
        type: form.type, label: form.label, description: form.description || null, unit: form.unit || null, field_group_id: form.field_group_id || null,
        required: form.required, searchable: form.searchable, filterable: form.filterable, visibility: form.visibility,
        options: hasOptions.value ? parseOptions(form.optionsText) : null, rules: Object.keys(rules).length ? rules : null, content_language: auth.user?.locale,
    };
    try {
        if (editing.value === 'new') await api('POST', `/api/v1/catalog/device-type-versions/${version.value!.id}/fields`, { ...body, key: form.key });
        else await api('PATCH', `/api/v1/catalog/field-definitions/${(editing.value as FieldDef).id}`, body);
        toast.push(t('deviceTypes.fieldSaved'), 'ok');
        editing.value = null;
        await loadType();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    }
}

// --- Vorschau
const values = ref<FieldValues>({});
const previewErrors = ref<Record<string, string[]>>({});
async function check() {
    previewErrors.value = {};
    try {
        await api('POST', `/api/v1/catalog/device-type-versions/${version.value!.id}/validate`, { values: values.value });
        toast.push(t('deviceTypes.checkOk'), 'ok');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) previewErrors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    }
}
const tabs = computed(() => [{ id: 'structure', label: t('deviceTypes.structure') }, { id: 'preview', label: t('deviceTypes.preview') }]);
const typeOptions = computed(() => FIELD_TYPES.map((v) => ({ value: v, label: t(`deviceTypes.types.${v}`) })));
const groupOptions = computed(() => [{ value: '', label: t('deviceTypes.ungrouped') }, ...groups.value.map((g) => ({ value: g.id, label: g.name }))]);
const visibilityOptions = computed(() => [{ value: 'customer_visible', label: t('deviceTypes.visCustomer') }, { value: 'internal', label: t('deviceTypes.visInternal') }]);
</script>

<template>
    <section>
        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed || !type" role="alert" class="flex items-center gap-3">
            <span>{{ t('deviceTypes.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <template v-else>
            <UiPageHeader :title="type.name" :subtitle="type.is_global ? t('deviceTypes.globalHint') : t('deviceTypes.ownHint')">
                <template #actions>
                    <UiButton data-test="back" @click="router.push({ name: 'device-types' })">{{ t('deviceTypes.back') }}</UiButton>
                    <UiButton v-if="canManage && type.editable" variant="danger" data-test="delete-type" @click="removing = true">{{ t('common.delete') }}</UiButton>
                </template>
            </UiPageHeader>

            <div v-if="version" class="mb-4 flex flex-wrap items-end gap-3">
                <UiSelect :model-value="version.id" :label="t('deviceTypes.version')" :options="versionOptions" data-test="version" @update:model-value="pick" />
                <UiPill :tone="tone(version.status)" data-test="status">{{ t(`deviceTypes.status.${version.status}`) }}</UiPill>
                <span v-if="version.approved_by" class="text-sm text-[var(--muted)]">{{ t('deviceTypes.approvedBy', { name: version.approved_by }) }}</span>
                <template v-if="canManage && type.editable">
                    <UiButton v-if="draft" variant="primary" data-test="approve" @click="approve">{{ t('deviceTypes.approve') }}</UiButton>
                    <UiButton v-if="version.status !== 'withdrawn'" data-test="withdraw" @click="withdraw">{{ t('deviceTypes.withdraw') }}</UiButton>
                    <UiButton v-if="draft" data-test="delete-draft" @click="removeDraft">{{ t('deviceTypes.deleteDraft') }}</UiButton>
                    <UiButton v-if="!hasDraft" data-test="derive" @click="derive">{{ t('deviceTypes.derive') }}</UiButton>
                </template>
            </div>
            <p v-if="version && !draft" class="ui-hint mt-0" data-test="locked">{{ t('deviceTypes.lockedHint') }}</p>

            <UiTabs v-model="tab" :tabs="tabs" :label="t('deviceTypes.title')" />

            <div v-if="version && tab === 'structure'" class="mt-4 flex flex-col gap-6">
                <form v-if="editable" novalidate class="flex flex-col gap-3" @submit.prevent="saveMeta">
                    <UiInput v-model="meta.source" :label="t('deviceTypes.source')" data-test="source" />
                    <UiTextarea v-model="meta.notes" :label="t('deviceTypes.notes')" :rows="2" />
                    <div><UiButton data-test="save-meta" @click="saveMeta">{{ t('deviceTypes.saveVersion') }}</UiButton></div>
                </form>
                <p v-else-if="version.source" class="m-0 text-[var(--muted)]">{{ t('deviceTypes.source') }}: {{ version.source }}</p>

                <section v-for="(g, gi) in [...groups, { id: '', name: t('deviceTypes.ungrouped'), sort_order: 9999 }]" :key="g.id || 'none'" :data-test="`group-${g.id || 'none'}`" class="rounded border border-[var(--border)] p-4">
                    <header class="mb-2 flex flex-wrap items-center gap-2">
                        <h3 class="m-0 flex-1 text-base font-semibold">{{ g.name }}</h3>
                        <template v-if="editable && g.id">
                            <UiButton :disabled="gi === 0" :aria-label="t('deviceTypes.moveUp')" data-test="group-up" @click="moveGroup(gi, -1)">↑</UiButton>
                            <UiButton :disabled="gi === groups.length - 1" :aria-label="t('deviceTypes.moveDown')" data-test="group-down" @click="moveGroup(gi, 1)">↓</UiButton>
                            <UiButton data-test="remove-group" @click="removeGroup(g)">{{ t('common.delete') }}</UiButton>
                        </template>
                        <UiButton v-if="editable" data-test="add-field" @click="openField('new', g.id)">{{ t('deviceTypes.addField') }}</UiButton>
                    </header>
                    <p v-if="fieldsOf(g.id || null).length === 0" class="m-0 text-[var(--muted)]">{{ t('deviceTypes.noFields') }}</p>
                    <ul v-else class="m-0 list-none p-0" data-test="fields">
                        <li
                            v-for="(f, fi) in fieldsOf(g.id || null)" :key="f.id" :draggable="editable" class="flex flex-wrap items-center gap-2 border-t border-[var(--border)] py-2 first:border-t-0"
                            :data-test="`field-${f.key}`" @dragstart="dragging = f.id" @dragover.prevent @drop.prevent="drop(fieldsOf(g.id || null), f.id)"
                        >
                            <span class="flex-1"><strong>{{ f.label }}</strong> <code class="text-sm text-[var(--muted)]">{{ f.key }}</code> · {{ t(`deviceTypes.types.${f.type}`) }}<span v-if="f.unit"> ({{ f.unit }})</span>
                                <UiPill v-if="f.required" tone="over">{{ t('deviceTypes.required') }}</UiPill>
                                <UiPill v-if="f.filterable" tone="svc">{{ t('deviceTypes.filterable') }}</UiPill>
                                <UiPill v-if="f.visibility === 'internal'" tone="lock">{{ t('deviceTypes.visInternal') }}</UiPill></span>
                            <template v-if="editable">
                                <UiButton :disabled="fi === 0" :aria-label="t('deviceTypes.moveUp')" data-test="field-up" @click="moveField(fieldsOf(g.id || null), fi, -1)">↑</UiButton>
                                <UiButton :disabled="fi === fieldsOf(g.id || null).length - 1" :aria-label="t('deviceTypes.moveDown')" data-test="field-down" @click="moveField(fieldsOf(g.id || null), fi, 1)">↓</UiButton>
                                <UiButton data-test="edit-field" @click="openField(f)">{{ t('common.edit') }}</UiButton>
                                <UiButton data-test="remove-field" @click="removeField(f)">{{ t('common.delete') }}</UiButton>
                            </template>
                        </li>
                    </ul>
                </section>

                <form v-if="editable" novalidate class="flex items-end gap-2" @submit.prevent="addGroup">
                    <UiInput v-model="groupName" :label="t('deviceTypes.groupName')" data-test="group-name" />
                    <UiButton type="submit" :disabled="!groupName.trim()" data-test="add-group">{{ t('deviceTypes.addGroup') }}</UiButton>
                </form>
            </div>

            <div v-if="version && tab === 'preview'" class="mt-4">
                <p class="ui-hint mt-0">{{ t('deviceTypes.previewHint') }}</p>
                <DynamicFieldForm v-model="values" :fields="version.fields" :groups="version.groups" :errors="previewErrors" />
                <div class="mt-4"><UiButton data-test="check" @click="check">{{ t('deviceTypes.check') }}</UiButton></div>
            </div>
        </template>

        <UiDialog :open="editing !== null" :title="editing === 'new' ? t('deviceTypes.addField') : t('deviceTypes.editField')" @close="editing = null">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="saveField">
                <UiInput v-if="editing === 'new'" v-model="form.key" :label="t('deviceTypes.key')" :hint="t('deviceTypes.keyHint')" required :error="err('key')" data-test="key" />
                <UiInput v-model="form.label" :label="t('deviceTypes.label')" required :error="err('label')" data-test="label" />
                <UiSelect v-model="form.type" :label="t('deviceTypes.type')" :options="typeOptions" data-test="type" />
                <UiInput v-model="form.description" :label="t('deviceTypes.fieldDescription')" />
                <UiInput v-model="form.unit" :label="t('deviceTypes.unit')" />
                <UiSelect v-model="form.field_group_id" :label="t('deviceTypes.group')" :options="groupOptions" />
                <UiTextarea v-if="hasOptions" v-model="form.optionsText" :label="t('deviceTypes.options')" :rows="4" :error="err('options')" data-test="options" />
                <p v-if="hasOptions" class="ui-hint m-0">{{ t('deviceTypes.optionsHint') }}</p>
                <UiInput v-for="k in ruleKeys" :key="k" v-model="form.rules[k]" :type="form.type === 'date' ? 'date' : 'number'" :label="t(`deviceTypes.rule.${k}`)" :error="err(`rules.${k}`) ?? err('rules')" :data-test="`rule-${k}`" />
                <UiSelect v-model="form.visibility" :label="t('deviceTypes.visibility')" :options="visibilityOptions" />
                <UiCheckbox v-model="form.required" :label="t('deviceTypes.required')" />
                <UiCheckbox v-model="form.filterable" :label="t('deviceTypes.filterable')" />
                <UiCheckbox v-model="form.searchable" :label="t('deviceTypes.searchable')" />
            </form>
            <template #footer>
                <UiButton @click="editing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!form.label.trim() || (editing === 'new' && !form.key.trim())" data-test="save-field" @click="saveField">{{ t('common.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="removing" :title="t('deviceTypes.deleteTitle')" @close="removing = false">
            <p class="m-0">{{ t('deviceTypes.deleteText', { name: type?.name ?? '' }) }}</p>
            <template #footer>
                <UiButton @click="removing = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="danger" data-test="confirm-delete" @click="removeType">{{ t('common.delete') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

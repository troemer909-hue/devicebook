<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import CatalogNav from '../../components/catalog/CatalogNav.vue';
import ChecklistPreview, { type ChecklistItem } from '../../components/checklists/ChecklistPreview.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiCheckbox from '../../components/ui/UiCheckbox.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';

interface VersionRef { id: string; version: number; status: string }
interface Checklist { id: string; name: string; kind: string; versions: VersionRef[] }
interface Version { id: string; version: number; status: string; usable: boolean; approved_by: string | null; items: ChecklistItem[] }
interface Draft { key: string; type: ChecklistItem['type']; label: string; help_text: string; required: boolean; unit: string; target_nominal: string; target_min: string; target_max: string; source_kind: string; source_text: string }

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToastStore();
const id = String(route.params.id);
const TYPES = ['yes_no', 'text', 'measurement', 'photo'];
const SOURCES = ['manufacturer', 'standard', 'internal'];

const list = ref<Checklist | null>(null);
const version = ref<Version | null>(null);
const items = ref<Draft[]>([]);
const errors = ref<Record<string, string[]>>({});
const failed = ref(false);
const busy = ref(false);
const preview = ref(false);
const dirty = ref(false);
const canManage = computed(() => auth.can('catalog.manage'));
const editable = computed(() => canManage.value && version.value?.status === 'draft');
const tone = (s: string) => (s === 'approved' ? 'ok' : s === 'draft' ? 'soon' : 'na');
const num = (v: number | null) => (v === null || v === undefined ? '' : String(v));
const toDraft = (i: ChecklistItem): Draft => ({ key: i.key, type: i.type, label: i.label, help_text: i.help_text ?? '', required: i.required, unit: i.unit ?? '', target_nominal: num(i.target_nominal), target_min: num(i.target_min), target_max: num(i.target_max), source_kind: i.source_kind ?? 'manufacturer', source_text: i.source_text ?? '' });
const numOrNull = (v: string) => (v.trim() === '' ? null : Number(v));
const toPayload = (d: Draft) => ({ key: d.key, type: d.type, label: d.label, help_text: d.help_text || null, required: d.required, unit: d.unit || null, target_nominal: numOrNull(d.target_nominal), target_min: numOrNull(d.target_min), target_max: numOrNull(d.target_max), source_kind: d.type === 'measurement' ? d.source_kind : null, source_text: d.source_text || null });
const previewItems = computed<ChecklistItem[]>(() => items.value.map((d) => ({ ...toPayload(d), type: d.type }) as ChecklistItem));
const err = (n: number, f: string) => errors.value[`items.${n}.${f}`]?.[0];

function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function open(versionId: string) {
    const v = (await api<{ data: Version }>('GET', `/api/v1/catalog/checklist-versions/${versionId}`)).data;
    version.value = v;
    items.value = v.items.map(toDraft);
    errors.value = {};
    dirty.value = false;
}
async function load(select?: string) {
    failed.value = false;
    try {
        list.value = (await api<{ data: Checklist }>('GET', `/api/v1/catalog/checklists/${id}`)).data;
        const vs = [...list.value.versions].sort((a, b) => b.version - a.version);
        await open(select ?? vs[0].id);
    } catch {
        failed.value = true;
    }
}
onMounted(() => load());

function add() {
    items.value.push({ key: `punkt_${items.value.length + 1}`, type: 'yes_no', label: '', help_text: '', required: false, unit: '', target_nominal: '', target_min: '', target_max: '', source_kind: 'manufacturer', source_text: '' });
    dirty.value = true;
}
function remove(n: number) {
    items.value.splice(n, 1);
    dirty.value = true;
}
function move(n: number, d: -1 | 1) {
    const m = n + d;
    if (m < 0 || m >= items.value.length) return;
    [items.value[n], items.value[m]] = [items.value[m], items.value[n]];
    dirty.value = true;
}
async function run(fn: () => Promise<void>) {
    busy.value = true;
    errors.value = {};
    try {
        await fn();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) {
            errors.value = e.errors;
            toast.push(messageFor(e), 'error');
        } else toast.push(t('auth.genericError'), 'error');
    } finally {
        busy.value = false;
    }
}
const save = () => run(async () => {
    await api('PUT', `/api/v1/catalog/checklist-versions/${version.value!.id}/items`, { items: items.value.map(toPayload) });
    toast.push(t('checklists.saved'), 'ok');
    await open(version.value!.id);
});
const approve = () => run(async () => {
    if (dirty.value) await api('PUT', `/api/v1/catalog/checklist-versions/${version.value!.id}/items`, { items: items.value.map(toPayload) });
    await api('POST', `/api/v1/catalog/checklist-versions/${version.value!.id}/approve`);
    toast.push(t('checklists.approved'), 'ok');
    await load(version.value!.id);
});
const derive = () => run(async () => {
    const made = (await api<{ data: { id: string } }>('POST', `/api/v1/catalog/checklists/${id}/versions`)).data;
    toast.push(t('checklists.derived'), 'ok');
    await load(made.id);
});
const withdraw = () => run(async () => {
    await api('POST', `/api/v1/catalog/checklist-versions/${version.value!.id}/withdraw`);
    toast.push(t('checklists.withdrawn'), 'ok');
    await load(version.value!.id);
});
const discard = () => run(async () => {
    await api('DELETE', `/api/v1/catalog/checklist-versions/${version.value!.id}`);
    toast.push(t('checklists.discarded'), 'ok');
    if (list.value!.versions.length <= 1) await router.push({ name: 'checklists' });
    else await load();
});
</script>

<template>
    <section>
        <UiPageHeader :title="list?.name ?? t('checklists.title')" :subtitle="list ? t(`checklists.kinds.${list.kind}`) : ''">
            <template #actions><UiButton @click="router.push({ name: 'checklists' })">{{ t('common.back') }}</UiButton></template>
        </UiPageHeader>
        <CatalogNav active="checklists" />

        <div v-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('checklists.loadFailed') }}</span><UiButton @click="load()">{{ t('common.retry') }}</UiButton></div>
        <p v-else-if="!list || !version" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <template v-else>
            <div class="mb-4 flex flex-wrap items-center gap-2" data-test="versions">
                <UiButton v-for="v in [...list.versions].sort((a, b) => b.version - a.version)" :key="v.id" :variant="v.id === version.id ? 'primary' : 'secondary'" :data-test="`version-${v.version}`" @click="open(v.id)">
                    v{{ v.version }} · {{ t(`checklists.status.${v.status}`) }}
                </UiButton>
                <UiPill :tone="tone(version.status)">{{ t(`checklists.status.${version.status}`) }}</UiPill>
                <span v-if="version.approved_by" class="text-sm text-[var(--muted)]">{{ t('checklists.approvedBy', { name: version.approved_by }) }}</span>
            </div>
            <p v-if="!editable && version.status !== 'draft'" class="mb-3 text-sm text-[var(--muted)]" data-test="readonly">{{ t('checklists.readonly') }}</p>

            <div class="mb-4 flex flex-wrap gap-2">
                <UiButton data-test="toggle-preview" @click="preview = !preview">{{ preview ? t('checklists.edit') : t('checklists.preview') }}</UiButton>
                <template v-if="canManage">
                    <UiButton v-if="editable" :loading="busy" :disabled="!dirty" data-test="save" @click="save">{{ t('common.save') }}</UiButton>
                    <UiButton v-if="editable" variant="primary" :loading="busy" :disabled="items.length === 0" data-test="approve" @click="approve">{{ t('checklists.approve') }}</UiButton>
                    <UiButton v-if="editable" :loading="busy" data-test="discard" @click="discard">{{ t('checklists.discard') }}</UiButton>
                    <UiButton v-if="version.status !== 'draft' && !list.versions.some((v) => v.status === 'draft')" :loading="busy" data-test="derive" @click="derive">{{ t('checklists.derive') }}</UiButton>
                    <UiButton v-if="version.status === 'approved'" :loading="busy" data-test="withdraw" @click="withdraw">{{ t('checklists.withdraw') }}</UiButton>
                </template>
            </div>

            <ChecklistPreview v-if="preview" :items="previewItems" />
            <template v-else>
                <p v-if="items.length === 0" class="text-[var(--muted)]" data-test="no-items">{{ t('checklists.noItems') }}</p>
                <ol class="flex flex-col gap-4">
                    <li v-for="(d, n) in items" :key="n" class="rounded-lg border border-[var(--border)] p-3" data-test="item">
                        <div class="grid gap-3 md:grid-cols-3">
                            <UiInput v-model="d.label" :label="t('checklists.itemLabel')" :disabled="!editable" :error="err(n, 'label')" data-test="label" @update:model-value="dirty = true" />
                            <UiInput v-model="d.key" :label="t('checklists.itemKey')" :disabled="!editable" :error="err(n, 'key')" @update:model-value="dirty = true" />
                            <UiSelect v-model="d.type" :label="t('checklists.itemType')" :disabled="!editable" :options="TYPES.map((x) => ({ value: x, label: t(`checklists.types.${x}`) }))" @update:model-value="dirty = true" />
                        </div>
                        <div v-if="d.type === 'measurement'" class="mt-3 grid gap-3 md:grid-cols-3" data-test="measurement">
                            <UiInput v-model="d.unit" :label="t('checklists.unit')" :disabled="!editable" :error="err(n, 'unit')" data-test="unit" @update:model-value="dirty = true" />
                            <UiInput v-model="d.target_nominal" :label="t('checklists.nominal')" :disabled="!editable" :error="err(n, 'target_nominal')" @update:model-value="dirty = true" />
                            <UiInput v-model="d.target_min" :label="t('checklists.min')" :disabled="!editable" :error="err(n, 'target_min')" @update:model-value="dirty = true" />
                            <UiInput v-model="d.target_max" :label="t('checklists.max')" :disabled="!editable" :error="err(n, 'target_max')" @update:model-value="dirty = true" />
                            <UiSelect v-model="d.source_kind" :label="t('checklists.sourceKind')" :disabled="!editable" :options="SOURCES.map((x) => ({ value: x, label: t(`checklists.sources.${x}`) }))" @update:model-value="dirty = true" />
                            <UiInput v-model="d.source_text" :label="t('checklists.sourceText')" :disabled="!editable" :error="err(n, 'source_text')" data-test="source" @update:model-value="dirty = true" />
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <UiCheckbox v-model="d.required" :label="t('checklists.required')" :disabled="!editable" @update:model-value="dirty = true" />
                            <span v-if="editable" class="ml-auto flex gap-2">
                                <UiButton data-test="up" :disabled="n === 0" @click="move(n, -1)">↑</UiButton>
                                <UiButton data-test="down" :disabled="n === items.length - 1" @click="move(n, 1)">↓</UiButton>
                                <UiButton data-test="remove" @click="remove(n)">{{ t('common.delete') }}</UiButton>
                            </span>
                        </div>
                    </li>
                </ol>
                <UiButton v-if="editable" class="mt-4" data-test="add" @click="add">{{ t('checklists.addItem') }}</UiButton>
            </template>
        </template>
    </section>
</template>

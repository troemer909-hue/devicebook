<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import CatalogNav from '../../components/catalog/CatalogNav.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface Row extends Record<string, unknown> { id: string; name: string; manufacturer_id: string; device_type_id: string; is_global: boolean; article_number: string | null; revisions: { revision: number; status: string }[] }
interface Named { id: string; name: string }

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const router = useRouter();

const rows = ref<Row[]>([]);
const manufacturers = ref<Named[]>([]);
const types = ref<Named[]>([]);
const loading = ref(true);
const failed = ref(false);
const q = ref('');
const manufacturerFilter = ref('');
const canManage = computed(() => auth.can('catalog.manage'));
const nameOf = (list: Named[], id: string) => list.find((x) => x.id === id)?.name ?? t('common.none');
const latest = (r: Row) => [...r.revisions].sort((a, b) => b.revision - a.revision)[0];
const tone = (s: string) => (s === 'approved' ? 'ok' : s === 'draft' ? 'soon' : 'na');

const columns = computed(() => [
    { key: 'name', label: t('catalog.colModel') }, { key: 'manufacturer', label: t('catalog.manufacturer') }, { key: 'type', label: t('catalog.deviceType') },
    { key: 'status', label: t('catalog.colStatus') }, { key: 'actions', label: t('catalog.colActions') },
]);
function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function loadRows() {
    const params = new URLSearchParams();
    if (q.value.trim()) params.set('q', q.value.trim());
    if (manufacturerFilter.value) params.set('manufacturer_id', manufacturerFilter.value);
    rows.value = (await api<{ data: Row[] }>('GET', `/api/v1/catalog/models${params.size ? `?${params}` : ''}`)).data;
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const [, m, ty] = await Promise.all([loadRows(), api<{ data: Named[] }>('GET', '/api/v1/catalog/manufacturers'), api<{ data: Named[] }>('GET', '/api/v1/catalog/device-types')]);
        manufacturers.value = m.data;
        types.value = ty.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);
let timer: ReturnType<typeof setTimeout> | undefined;
watch([q, manufacturerFilter], () => {
    clearTimeout(timer);
    timer = setTimeout(() => void loadRows().catch(() => (failed.value = true)), 250);
});

const creating = ref(false);
const form = reactive({ name: '', manufacturer_id: '', device_type_id: '', article_number: '' });
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
function openCreate() {
    Object.assign(form, { name: '', manufacturer_id: manufacturers.value[0]?.id ?? '', device_type_id: types.value[0]?.id ?? '', article_number: '' });
    errors.value = {};
    creating.value = true;
}
async function create() {
    errors.value = {};
    try {
        const made = (await api<{ data: { id: string } }>('POST', '/api/v1/catalog/models', { ...form, article_number: form.article_number || null, content_language: auth.user?.locale })).data;
        toast.push(t('catalog.created'), 'ok');
        creating.value = false;
        await router.push({ name: 'catalog-model', params: { id: made.id } });
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    }
}
async function copy(r: Row) {
    try {
        const made = (await api<{ data: { id: string } }>('POST', `/api/v1/catalog/models/${r.id}/copy`)).data;
        toast.push(t('catalog.copied'), 'ok');
        await router.push({ name: 'catalog-model', params: { id: made.id } });
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('nav.catalog')" :subtitle="t('catalog.modelsSubtitle')">
            <template #actions>
                <UiButton v-if="canManage" variant="primary" data-test="create" @click="openCreate">{{ t('catalog.createModel') }}</UiButton>
            </template>
        </UiPageHeader>
        <CatalogNav active="models" />

        <div class="mb-4 flex flex-wrap items-end gap-3">
            <UiInput v-model="q" type="search" :label="t('catalog.search')" data-test="search" />
            <UiSelect v-model="manufacturerFilter" :label="t('catalog.manufacturer')" :options="[{ value: '', label: t('catalog.allManufacturers') }, ...manufacturers.map((m) => ({ value: m.id, label: m.name }))]" data-test="manufacturer-filter" />
        </div>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('catalog.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('catalog.emptyModels')" :text="canManage ? t('catalog.emptyModelsText') : t('catalog.emptyReadOnly')" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('catalog.tabs.models')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong> <UiPill v-if="row.is_global" tone="svc">{{ t('catalog.global') }}</UiPill></template>
            <template #cell-manufacturer="{ row }">{{ nameOf(manufacturers, row.manufacturer_id) }}</template>
            <template #cell-type="{ row }">{{ nameOf(types, row.device_type_id) }}</template>
            <template #cell-status="{ row }"><UiPill v-if="latest(row)" :tone="tone(latest(row).status)">r{{ latest(row).revision }} · {{ t(`deviceTypes.status.${latest(row).status}`) }}</UiPill></template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <UiButton data-test="open" @click="router.push({ name: 'catalog-model', params: { id: row.id } })">{{ t('deviceTypes.open') }}</UiButton>
                    <UiButton v-if="canManage" data-test="copy" @click="copy(row)">{{ t('deviceTypes.copy') }}</UiButton>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="creating" :title="t('catalog.createModel')" @close="creating = false">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="create">
                <UiInput v-model="form.name" :label="t('catalog.name')" required :error="err('name')" data-test="name" />
                <UiSelect v-model="form.manufacturer_id" :label="t('catalog.manufacturer')" :options="manufacturers.map((m) => ({ value: m.id, label: m.name }))" data-test="manufacturer" />
                <p v-if="err('manufacturer_id')" role="alert" class="m-0 text-sm text-[var(--danger)]">{{ err('manufacturer_id') }}</p>
                <UiSelect v-model="form.device_type_id" :label="t('catalog.deviceType')" :options="types.map((x) => ({ value: x.id, label: x.name }))" data-test="type" />
                <UiInput v-model="form.article_number" :label="t('catalog.articleNumber')" :error="err('article_number')" />
            </form>
            <template #footer>
                <UiButton @click="creating = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!form.name.trim() || !form.manufacturer_id || !form.device_type_id" data-test="save-create" @click="create">{{ t('common.create') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

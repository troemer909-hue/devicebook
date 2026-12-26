<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';
import { OPERATING_STATUSES, operatingTone } from './status';

interface Row extends Record<string, unknown> {
    id: string; name: string; serial_number: string | null; inventory_number: string | null; operating_status: string; incomplete: boolean;
    organization_name?: string; site_name?: string | null; device_type_name?: string; manufacturer_name?: string | null;
}
interface Named { id: string; name: string; organization_id?: string }
interface Meta { current_page: number; last_page: number; total: number }
interface SavedFilter { name: string; q: string; site_id: string; manufacturer_id: string; operating_status: string; device_type_id: string }

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const router = useRouter();
const route = useRoute();

const rows = ref<Row[]>([]);
const meta = ref<Meta>({ current_page: 1, last_page: 1, total: 0 });
const sites = ref<Named[]>([]);
const manufacturers = ref<Named[]>([]);
const types = ref<Named[]>([]);
const organizations = ref<Named[]>([]);
const loading = ref(true);
const failed = ref(false);
const FILTER_KEYS = ['q', 'site_id', 'manufacturer_id', 'operating_status', 'device_type_id', 'deadline_status'] as const;
const filter = reactive({ q: '', site_id: '', manufacturer_id: '', operating_status: '', device_type_id: '', deadline_status: '' });
// Vorbelegung aus der Adresse (z. B. Kacheln des Dashboards)
for (const k of FILTER_KEYS) {
    const v = route.query[k];
    if (typeof v === 'string') filter[k] = v;
}
const sort = reactive<{ key: string; dir: 'asc' | 'desc' }>({ key: 'name', dir: 'asc' });
const page = ref(1);
const canManage = computed(() => auth.can('devices.manage'));

const columns = computed(() => [
    { key: 'name', label: t('devices.colName'), sortable: true }, { key: 'serial_number', label: t('devices.serialNumber'), sortable: true },
    { key: 'type', label: t('devices.deviceType') }, { key: 'site', label: t('devices.site') },
    { key: 'operating', label: t('devices.operatingStatus') }, { key: 'deadline', label: t('devices.deadlineStatus') },
]);
const statusOptions = computed(() => [{ value: '', label: t('devices.allStatuses') }, ...OPERATING_STATUSES.map((s) => ({ value: s, label: t(`devices.status.${s}`) }))]);

function query(): string {
    const p = new URLSearchParams();
    for (const [k, v] of Object.entries(filter)) if (v.trim()) p.set(k, v.trim());
    p.set('sort', sort.key);
    p.set('direction', sort.dir);
    p.set('page', String(page.value));
    return p.toString();
}
async function loadRows() {
    const res = await api<{ data: Row[]; meta: Meta }>('GET', `/api/v1/devices?${query()}`);
    rows.value = res.data;
    meta.value = res.meta;
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const [, s, m, ty, o] = await Promise.all([
            loadRows(), api<{ data: Named[] }>('GET', '/api/v1/sites'), api<{ data: Named[] }>('GET', '/api/v1/catalog/manufacturers'),
            api<{ data: Named[] }>('GET', '/api/v1/catalog/device-types'),
            auth.can('organizations.view') ? api<{ data: Named[] }>('GET', '/api/v1/organizations') : Promise.resolve({ data: [] as Named[] }),
        ]);
        sites.value = s.data; manufacturers.value = m.data; types.value = ty.data; organizations.value = o.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);
let timer: ReturnType<typeof setTimeout> | undefined;
watch(filter, () => {
    page.value = 1;
    clearTimeout(timer);
    timer = setTimeout(() => void loadRows().catch(() => (failed.value = true)), 250);
});
function onSort(key: string) {
    if (sort.key === key) sort.dir = sort.dir === 'asc' ? 'desc' : 'asc';
    else { sort.key = key; sort.dir = 'asc'; }
    void loadRows().catch(() => (failed.value = true));
}
function goto(p: number) {
    page.value = p;
    void loadRows().catch(() => (failed.value = true));
}
const open = (id: string) => router.push({ name: 'device', params: { id } });

// Gespeicherte Filter (nur lokal im Browser, je Benutzer)
const storeKey = computed(() => `devicebook.deviceFilters.${auth.user?.id ?? 'anon'}`);
const saved = ref<SavedFilter[]>([]);
const savedChoice = ref('');
const savingFilter = ref(false);
const filterName = ref('');
function readSaved() {
    try { saved.value = JSON.parse(localStorage.getItem(storeKey.value) ?? '[]') as SavedFilter[]; } catch { saved.value = []; }
}
function writeSaved() { localStorage.setItem(storeKey.value, JSON.stringify(saved.value)); }
onMounted(readSaved);
function saveFilter() {
    const name = filterName.value.trim();
    if (!name) return;
    saved.value = [...saved.value.filter((f) => f.name !== name), { name, ...filter }];
    writeSaved();
    savedChoice.value = name;
    savingFilter.value = false;
    filterName.value = '';
    toast.push(t('devices.filterSaved'), 'ok');
}
watch(savedChoice, (name) => {
    const f = saved.value.find((x) => x.name === name);
    if (f) Object.assign(filter, { q: f.q, site_id: f.site_id, manufacturer_id: f.manufacturer_id, operating_status: f.operating_status, device_type_id: f.device_type_id });
});
function removeFilter() {
    saved.value = saved.value.filter((f) => f.name !== savedChoice.value);
    writeSaved();
    savedChoice.value = '';
}

// Anlegen
const creating = ref(false);
const form = reactive({ organization_id: '', device_type_id: '', name: '', serial_number: '', site_id: '' });
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
const orgSites = computed(() => sites.value.filter((s) => !form.organization_id || (s as Named).organization_id === form.organization_id));
function openCreate() {
    Object.assign(form, { organization_id: organizations.value[0]?.id ?? '', device_type_id: types.value[0]?.id ?? '', name: '', serial_number: '', site_id: '' });
    errors.value = {};
    creating.value = true;
}
async function create() {
    errors.value = {};
    try {
        const body = { ...form, serial_number: form.serial_number || null, site_id: form.site_id || null, content_language: auth.user?.locale };
        const made = (await api<{ data: { id: string } }>('POST', '/api/v1/devices', body)).data;
        toast.push(t('devices.created'), 'ok');
        creating.value = false;
        await router.push({ name: 'device', params: { id: made.id } });
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(t('auth.genericError'), 'error');
    }
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('nav.devices')" :subtitle="t('devices.subtitle')">
            <template #actions>
                <UiButton v-if="auth.can('devices.import')" data-test="import" @click="router.push({ name: 'device-import' })">{{ t('devices.import') }}</UiButton>
                <UiButton v-if="canManage" variant="primary" data-test="create" @click="openCreate">{{ t('devices.create') }}</UiButton>
            </template>
        </UiPageHeader>

        <div class="mb-4 flex flex-wrap items-end gap-3">
            <UiInput v-model="filter.q" type="search" :label="t('devices.search')" data-test="search" />
            <UiSelect v-model="filter.site_id" :label="t('devices.site')" :options="[{ value: '', label: t('devices.allSites') }, ...sites.map((s) => ({ value: s.id, label: s.name }))]" data-test="site-filter" />
            <UiSelect v-model="filter.manufacturer_id" :label="t('devices.manufacturer')" :options="[{ value: '', label: t('devices.allManufacturers') }, ...manufacturers.map((s) => ({ value: s.id, label: s.name }))]" data-test="manufacturer-filter" />
            <UiSelect v-model="filter.device_type_id" :label="t('devices.deviceType')" :options="[{ value: '', label: t('devices.allTypes') }, ...types.map((s) => ({ value: s.id, label: s.name }))]" data-test="type-filter" />
            <UiSelect v-model="filter.operating_status" :label="t('devices.operatingStatus')" :options="statusOptions" data-test="status-filter" />
            <UiSelect v-model="filter.deadline_status" :label="t('devices.deadlineStatus')" :options="[{ value: '', label: t('devices.allDeadlines') }, { value: 'soon', label: t('devices.deadlineSoon') }, { value: 'overdue', label: t('devices.deadlineOverdue') }]" data-test="deadline-filter" />
            <UiSelect v-model="savedChoice" :label="t('devices.savedFilters')" :options="[{ value: '', label: t('devices.noSavedFilter') }, ...saved.map((f) => ({ value: f.name, label: f.name }))]" data-test="saved-filter" />
            <UiButton data-test="save-filter" @click="savingFilter = true">{{ t('devices.saveFilter') }}</UiButton>
            <UiButton v-if="savedChoice" data-test="remove-filter" @click="removeFilter">{{ t('devices.removeFilter') }}</UiButton>
        </div>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('devices.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('devices.empty')" :text="canManage ? t('devices.emptyText') : t('devices.emptyReadOnly')" />
        <template v-else>
            <div class="hidden md:block" data-test="table">
                <UiTable :columns="columns" :rows="rows" row-key="id" :sort-key="sort.key" :sort-dir="sort.dir" :caption="t('nav.devices')" @sort="onSort" @row-click="(r: Row) => open(r.id)">
                    <template #cell-name="{ row }">
                        <a :href="`/geraete/${row.id}`" class="font-semibold" data-test="row-link" @click.prevent.stop="open(row.id)">{{ row.name }}</a>
                        <UiPill v-if="row.incomplete" tone="soon">{{ t('devices.incomplete') }}</UiPill>
                    </template>
                    <template #cell-serial_number="{ row }">{{ row.serial_number ?? t('common.none') }}</template>
                    <template #cell-type="{ row }">{{ row.device_type_name }}<br><small class="text-[var(--muted)]">{{ row.manufacturer_name ?? '' }}</small></template>
                    <template #cell-site="{ row }">{{ row.site_name ?? t('common.none') }}<br><small class="text-[var(--muted)]">{{ row.organization_name }}</small></template>
                    <template #cell-operating="{ row }"><UiPill :tone="operatingTone(row.operating_status)" data-test="operating">{{ t(`devices.status.${row.operating_status}`) }}</UiPill></template>
                    <template #cell-deadline><UiPill tone="na" data-test="deadline">{{ t('devices.deadline.not_assessable') }}</UiPill></template>
                </UiTable>
            </div>
            <ul class="m-0 flex list-none flex-col gap-3 p-0 md:hidden" data-test="cards">
                <li v-for="r in rows" :key="r.id" class="rounded border border-[var(--border)] bg-[var(--surface)] p-4" data-test="card">
                    <a :href="`/geraete/${r.id}`" class="font-semibold" @click.prevent="open(r.id)">{{ r.name }}</a>
                    <div class="text-sm text-[var(--muted)]">{{ r.device_type_name }} · {{ r.serial_number ?? t('common.none') }}</div>
                    <div class="text-sm">{{ r.site_name ?? t('common.none') }}</div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <UiPill :tone="operatingTone(r.operating_status)">{{ t(`devices.status.${r.operating_status}`) }}</UiPill>
                        <UiPill tone="na">{{ t('devices.deadline.not_assessable') }}</UiPill>
                    </div>
                </li>
            </ul>
            <nav class="mt-4 flex items-center gap-3" :aria-label="t('devices.pagination')">
                <UiButton :disabled="meta.current_page <= 1" data-test="prev" @click="goto(meta.current_page - 1)">{{ t('devices.prev') }}</UiButton>
                <span data-test="pageinfo">{{ t('devices.pageInfo', { page: meta.current_page, pages: meta.last_page, total: meta.total }) }}</span>
                <UiButton :disabled="meta.current_page >= meta.last_page" data-test="next" @click="goto(meta.current_page + 1)">{{ t('devices.next') }}</UiButton>
            </nav>
        </template>

        <UiDialog :open="savingFilter" :title="t('devices.saveFilter')" @close="savingFilter = false">
            <UiInput v-model="filterName" :label="t('devices.filterName')" data-test="filter-name" />
            <template #footer>
                <UiButton @click="savingFilter = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!filterName.trim()" data-test="save-filter-confirm" @click="saveFilter">{{ t('common.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="creating" :title="t('devices.create')" @close="creating = false">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="create">
                <UiSelect v-model="form.organization_id" :label="t('devices.customer')" :options="organizations.map((o) => ({ value: o.id, label: o.name }))" data-test="customer" />
                <p v-if="err('organization_id')" role="alert" class="m-0 text-sm text-[var(--danger)]">{{ err('organization_id') }}</p>
                <UiSelect v-model="form.device_type_id" :label="t('devices.deviceType')" :options="types.map((o) => ({ value: o.id, label: o.name }))" data-test="type" />
                <p v-if="err('device_type_id') || err('device_type_version_id')" role="alert" class="m-0 text-sm text-[var(--danger)]">{{ err('device_type_id') ?? err('device_type_version_id') }}</p>
                <UiInput v-model="form.name" :label="t('devices.colName')" required :error="err('name')" data-test="name" />
                <UiInput v-model="form.serial_number" :label="t('devices.serialNumber')" :error="err('serial_number')" data-test="serial" />
                <UiSelect v-model="form.site_id" :label="t('devices.site')" :options="[{ value: '', label: t('common.none') }, ...orgSites.map((o) => ({ value: o.id, label: o.name }))]" data-test="site" />
                <p v-if="err('site_id')" role="alert" class="m-0 text-sm text-[var(--danger)]">{{ err('site_id') }}</p>
            </form>
            <template #footer>
                <UiButton @click="creating = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!form.name.trim() || !form.organization_id || !form.device_type_id" data-test="save-create" @click="create">{{ t('common.create') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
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
import UiTable from '../../components/ui/UiTable.vue';

interface Manufacturer extends Record<string, unknown> { id: string; name: string; country: string | null; website: string | null; is_global: boolean; editable: boolean }
interface Brand { id: string; name: string; manufacturer_id: string; is_global: boolean; editable: boolean }

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

const rows = ref<Manufacturer[]>([]);
const brands = ref<Brand[]>([]);
const loading = ref(true);
const failed = ref(false);
const q = ref('');
const canManage = computed(() => auth.can('catalog.manage'));
const visible = computed(() => rows.value.filter((r) => r.name.toLowerCase().includes(q.value.trim().toLowerCase()) || brandsOf(r.id).some((b) => b.name.toLowerCase().includes(q.value.trim().toLowerCase()))));
const brandsOf = (id: string) => brands.value.filter((b) => b.manufacturer_id === id);
const columns = computed(() => [
    { key: 'name', label: t('catalog.name') }, { key: 'country', label: t('catalog.country') }, { key: 'brands', label: t('catalog.brands') }, { key: 'actions', label: t('catalog.colActions') },
]);
function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const [m, b] = await Promise.all([api<{ data: Manufacturer[] }>('GET', '/api/v1/catalog/manufacturers'), api<{ data: Brand[] }>('GET', '/api/v1/catalog/brands')]);
        rows.value = m.data;
        brands.value = b.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

const editing = ref<Manufacturer | 'new' | null>(null);
const form = reactive({ name: '', country: '', website: '' });
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
function openEdit(m: Manufacturer | 'new') {
    editing.value = m;
    errors.value = {};
    Object.assign(form, m === 'new' ? { name: '', country: '', website: '' } : { name: m.name, country: m.country ?? '', website: m.website ?? '' });
}
async function save() {
    errors.value = {};
    const body = { name: form.name, country: form.country ? form.country.toUpperCase() : null, website: form.website || null, content_language: auth.user?.locale };
    try {
        if (editing.value === 'new') await api('POST', '/api/v1/catalog/manufacturers', body);
        else await api('PATCH', `/api/v1/catalog/manufacturers/${(editing.value as Manufacturer).id}`, body);
        toast.push(t('catalog.saved'), 'ok');
        editing.value = null;
        await load();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    }
}
async function run(action: () => Promise<unknown>, ok: string) {
    try {
        await action();
        toast.push(t(ok), 'ok');
        await load();
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
const copy = (m: Manufacturer) => run(() => api('POST', `/api/v1/catalog/manufacturers/${m.id}/copy`), 'catalog.copied');
const remove = (m: Manufacturer) => run(() => api('DELETE', `/api/v1/catalog/manufacturers/${m.id}`), 'catalog.deleted');

const brandFor = ref<Manufacturer | null>(null);
const brandName = ref('');
const addBrand = async () => {
    await run(() => api('POST', '/api/v1/catalog/brands', { name: brandName.value, manufacturer_id: brandFor.value!.id, content_language: auth.user?.locale }), 'catalog.saved');
    brandName.value = '';
};
const removeBrand = (b: Brand) => run(() => api('DELETE', `/api/v1/catalog/brands/${b.id}`), 'catalog.deleted');
</script>

<template>
    <section>
        <UiPageHeader :title="t('nav.catalog')" :subtitle="t('catalog.manufacturersSubtitle')">
            <template #actions>
                <UiButton v-if="canManage" variant="primary" data-test="create" @click="openEdit('new')">{{ t('catalog.createManufacturer') }}</UiButton>
            </template>
        </UiPageHeader>
        <CatalogNav active="manufacturers" />
        <div class="mb-4"><UiInput v-model="q" type="search" :label="t('catalog.search')" data-test="search" /></div>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('catalog.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="visible.length === 0" :title="t('catalog.emptyManufacturers')" :text="canManage ? t('catalog.emptyManufacturersText') : t('catalog.emptyReadOnly')" />
        <UiTable v-else :columns="columns" :rows="visible" row-key="id" :caption="t('catalog.tabs.manufacturers')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong> <UiPill v-if="row.is_global" tone="svc">{{ t('catalog.global') }}</UiPill></template>
            <template #cell-country="{ row }">{{ row.country ?? t('common.none') }}</template>
            <template #cell-brands="{ row }">{{ brandsOf(row.id as string).map((b) => b.name).join(', ') || t('common.none') }}</template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <UiButton data-test="brands" @click="brandFor = row">{{ t('catalog.brands') }}</UiButton>
                    <template v-if="canManage">
                        <UiButton v-if="row.is_global" data-test="copy" @click="copy(row)">{{ t('deviceTypes.copy') }}</UiButton>
                        <template v-else>
                            <UiButton data-test="edit" @click="openEdit(row)">{{ t('common.edit') }}</UiButton>
                            <UiButton data-test="delete" @click="remove(row)">{{ t('common.delete') }}</UiButton>
                        </template>
                    </template>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="editing !== null" :title="editing === 'new' ? t('catalog.createManufacturer') : t('common.edit')" @close="editing = null">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('catalog.name')" required :error="err('name')" data-test="name" />
                <UiInput v-model="form.country" :label="t('catalog.country')" :hint="t('catalog.countryHint')" :error="err('country')" />
                <UiInput v-model="form.website" :label="t('catalog.website')" :error="err('website')" />
            </form>
            <template #footer>
                <UiButton @click="editing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!form.name.trim()" data-test="save" @click="save">{{ t('common.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="brandFor !== null" :title="t('catalog.brandsOf', { name: brandFor?.name ?? '' })" @close="brandFor = null">
            <p v-if="brandFor && brandsOf(brandFor.id).length === 0" class="m-0 text-[var(--muted)]" data-test="no-brands">{{ t('catalog.noBrands') }}</p>
            <ul v-else-if="brandFor" class="m-0 list-none p-0" data-test="brand-list">
                <li v-for="b in brandsOf(brandFor.id)" :key="b.id" class="flex items-center justify-between py-1">
                    <span>{{ b.name }} <UiPill v-if="b.is_global" tone="svc">{{ t('catalog.global') }}</UiPill></span>
                    <UiButton v-if="canManage && b.editable" data-test="remove-brand" @click="removeBrand(b)">{{ t('common.delete') }}</UiButton>
                </li>
            </ul>
            <form v-if="canManage" novalidate class="mt-3 flex items-end gap-2" @submit.prevent="addBrand">
                <UiInput v-model="brandName" :label="t('catalog.brandName')" data-test="brand-name" />
                <UiButton type="submit" :disabled="!brandName.trim()" data-test="add-brand">{{ t('common.create') }}</UiButton>
            </form>
            <template #footer><UiButton @click="brandFor = null">{{ t('common.close') }}</UiButton></template>
        </UiDialog>
    </section>
</template>

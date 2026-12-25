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
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface Category extends Record<string, unknown> { id: string; name: string; parent_id: string | null; is_global: boolean }

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

const rows = ref<Category[]>([]);
const loading = ref(true);
const failed = ref(false);
const canManage = computed(() => auth.can('catalog.manage'));
const parentName = (id: string | null) => rows.value.find((r) => r.id === id)?.name ?? t('common.none');
const columns = computed(() => [{ key: 'name', label: t('catalog.name') }, { key: 'parent', label: t('catalog.parent') }, { key: 'actions', label: t('catalog.colActions') }]);
function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        rows.value = (await api<{ data: Category[] }>('GET', '/api/v1/catalog/categories')).data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

const editing = ref<Category | 'new' | null>(null);
const form = reactive({ name: '', parent_id: '' });
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
const parentOptions = computed(() => [{ value: '', label: t('common.none') }, ...rows.value.filter((r) => editing.value === 'new' || r.id !== (editing.value as Category | null)?.id).map((r) => ({ value: r.id, label: r.name }))]);
function openEdit(c: Category | 'new') {
    editing.value = c;
    errors.value = {};
    Object.assign(form, c === 'new' ? { name: '', parent_id: '' } : { name: c.name, parent_id: c.parent_id ?? '' });
}
async function save() {
    errors.value = {};
    const body = { name: form.name, parent_id: form.parent_id || null, content_language: auth.user?.locale };
    try {
        if (editing.value === 'new') await api('POST', '/api/v1/catalog/categories', body);
        else await api('PATCH', `/api/v1/catalog/categories/${(editing.value as Category).id}`, body);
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
const copy = (c: Category) => run(() => api('POST', `/api/v1/catalog/categories/${c.id}/copy`), 'catalog.copied');
const remove = (c: Category) => run(() => api('DELETE', `/api/v1/catalog/categories/${c.id}`), 'catalog.deleted');
</script>

<template>
    <section>
        <UiPageHeader :title="t('nav.catalog')" :subtitle="t('catalog.categoriesSubtitle')">
            <template #actions>
                <UiButton v-if="canManage" variant="primary" data-test="create" @click="openEdit('new')">{{ t('catalog.createCategory') }}</UiButton>
            </template>
        </UiPageHeader>
        <CatalogNav active="categories" />

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('catalog.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('catalog.emptyCategories')" :text="canManage ? t('catalog.emptyCategoriesText') : t('catalog.emptyReadOnly')" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('catalog.tabs.categories')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong> <UiPill v-if="row.is_global" tone="svc">{{ t('catalog.global') }}</UiPill></template>
            <template #cell-parent="{ row }">{{ parentName(row.parent_id as string | null) }}</template>
            <template #cell-actions="{ row }">
                <span v-if="canManage" class="flex flex-wrap gap-2">
                    <UiButton v-if="row.is_global" data-test="copy" @click="copy(row)">{{ t('deviceTypes.copy') }}</UiButton>
                    <template v-else>
                        <UiButton data-test="edit" @click="openEdit(row)">{{ t('common.edit') }}</UiButton>
                        <UiButton data-test="delete" @click="remove(row)">{{ t('common.delete') }}</UiButton>
                    </template>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="editing !== null" :title="editing === 'new' ? t('catalog.createCategory') : t('common.edit')" @close="editing = null">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('catalog.name')" required :error="err('name')" data-test="name" />
                <UiSelect v-model="form.parent_id" :label="t('catalog.parent')" :options="parentOptions" data-test="parent" />
                <p v-if="err('parent_id')" role="alert" class="m-0 text-sm text-[var(--danger)]">{{ err('parent_id') }}</p>
            </form>
            <template #footer>
                <UiButton @click="editing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :disabled="!form.name.trim()" data-test="save" @click="save">{{ t('common.save') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

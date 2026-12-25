<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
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

interface TypeRow extends Record<string, unknown> { id: string; name: string; category_id: string | null; is_global: boolean; versions: { version: number; status: string }[] }
interface Category { id: string; name: string }

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const router = useRouter();

const rows = ref<TypeRow[]>([]);
const categories = ref<Category[]>([]);
const loading = ref(true);
const failed = ref(false);
const canManage = computed(() => auth.can('catalog.manage'));
const categoryName = (id: string | null) => categories.value.find((c) => c.id === id)?.name ?? t('common.none');
const latest = (r: TypeRow) => [...r.versions].sort((a, b) => b.version - a.version)[0];
const tone = (s: string) => (s === 'approved' ? 'ok' : s === 'draft' ? 'soon' : 'na');

const columns = computed(() => [
    { key: 'name', label: t('deviceTypes.colName') },
    { key: 'category', label: t('deviceTypes.category') },
    { key: 'status', label: t('deviceTypes.colStatus') },
    { key: 'actions', label: t('deviceTypes.colActions') },
]);

function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const [types, cats] = await Promise.all([
            api<{ data: TypeRow[] }>('GET', '/api/v1/catalog/device-types'),
            api<{ data: Category[] }>('GET', '/api/v1/catalog/categories'),
        ]);
        rows.value = types.data;
        categories.value = cats.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

const creating = ref(false);
const form = reactive({ name: '', category_id: '', description: '' });
const errors = ref<Record<string, string[]>>({});
const saving = ref(false);
const err = (f: string) => errors.value[f]?.[0];
function openCreate() {
    Object.assign(form, { name: '', category_id: '', description: '' });
    errors.value = {};
    creating.value = true;
}
async function create() {
    saving.value = true;
    errors.value = {};
    try {
        const made = (await api<{ data: { id: string } }>('POST', '/api/v1/catalog/device-types', { name: form.name, category_id: form.category_id || null, description: form.description || null, content_language: auth.user?.locale })).data;
        toast.push(t('deviceTypes.created'), 'ok');
        creating.value = false;
        await router.push({ name: 'device-type', params: { id: made.id } });
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    } finally {
        saving.value = false;
    }
}
async function copy(r: TypeRow) {
    try {
        const made = (await api<{ data: { id: string } }>('POST', `/api/v1/catalog/device-types/${r.id}/copy`)).data;
        toast.push(t('deviceTypes.copied'), 'ok');
        await router.push({ name: 'device-type', params: { id: made.id } });
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('deviceTypes.title')" :subtitle="t('deviceTypes.subtitle')">
            <template #actions>
                <UiButton v-if="canManage" variant="primary" data-test="create" @click="openCreate">{{ t('deviceTypes.create') }}</UiButton>
            </template>
        </UiPageHeader>
        <CatalogNav active="types" />

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('deviceTypes.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('deviceTypes.empty')" :text="canManage ? t('deviceTypes.emptyText') : t('deviceTypes.emptyReadOnly')" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('deviceTypes.title')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong> <UiPill v-if="row.is_global" tone="svc">{{ t('deviceTypes.global') }}</UiPill></template>
            <template #cell-category="{ row }">{{ categoryName(row.category_id) }}</template>
            <template #cell-status="{ row }"><UiPill v-if="latest(row)" :tone="tone(latest(row).status)">v{{ latest(row).version }} · {{ t(`deviceTypes.status.${latest(row).status}`) }}</UiPill></template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <UiButton data-test="open" @click="router.push({ name: 'device-type', params: { id: row.id } })">{{ t('deviceTypes.open') }}</UiButton>
                    <UiButton v-if="canManage" data-test="copy" @click="copy(row)">{{ t('deviceTypes.copy') }}</UiButton>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="creating" :title="t('deviceTypes.createTitle')" @close="creating = false">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="create">
                <UiInput v-model="form.name" :label="t('deviceTypes.name')" required :error="err('name')" />
                <UiSelect v-model="form.category_id" :label="t('deviceTypes.category')" :options="[{ value: '', label: t('common.none') }, ...categories.map((c) => ({ value: c.id, label: c.name }))]" />
                <UiInput v-model="form.description" :label="t('deviceTypes.description')" :error="err('description')" />
            </form>
            <template #footer>
                <UiButton @click="creating = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" :disabled="!form.name.trim()" data-test="save-create" @click="create">{{ t('common.create') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

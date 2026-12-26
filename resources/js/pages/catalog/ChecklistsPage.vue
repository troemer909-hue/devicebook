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

interface Row extends Record<string, unknown> { id: string; name: string; kind: string; device_type_id: string; versions: { version: number; status: string }[] }
interface TypeOpt { id: string; name: string }

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const router = useRouter();
const KINDS = ['maintenance', 'inspection', 'calibration', 'other'];

const rows = ref<Row[]>([]);
const types = ref<TypeOpt[]>([]);
const loading = ref(true);
const failed = ref(false);
const canManage = computed(() => auth.can('catalog.manage'));
const typeName = (id: string) => types.value.find((x) => x.id === id)?.name ?? t('common.none');
const latest = (r: Row) => [...r.versions].sort((a, b) => b.version - a.version)[0];
const tone = (s: string) => (s === 'approved' ? 'ok' : s === 'draft' ? 'soon' : 'na');
const columns = computed(() => [
    { key: 'name', label: t('checklists.colName') }, { key: 'kind', label: t('checklists.kind') }, { key: 'type', label: t('checklists.deviceType') },
    { key: 'status', label: t('checklists.colStatus') }, { key: 'actions', label: t('checklists.colActions') },
]);

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const [lists, tp] = await Promise.all([api<{ data: Row[] }>('GET', '/api/v1/catalog/checklists'), api<{ data: TypeOpt[] }>('GET', '/api/v1/catalog/device-types')]);
        rows.value = lists.data;
        types.value = tp.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

const creating = ref(false);
const saving = ref(false);
const form = reactive({ name: '', kind: 'maintenance', device_type_id: '' });
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
function openCreate() {
    Object.assign(form, { name: '', kind: 'maintenance', device_type_id: types.value[0]?.id ?? '' });
    errors.value = {};
    creating.value = true;
}
async function create() {
    saving.value = true;
    errors.value = {};
    try {
        const made = (await api<{ data: { id: string } }>('POST', '/api/v1/catalog/checklists', { ...form, content_language: auth.user?.locale })).data;
        toast.push(t('checklists.created'), 'ok');
        creating.value = false;
        await router.push({ name: 'checklist', params: { id: made.id } });
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(t('auth.genericError'), 'error');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('checklists.title')" :subtitle="t('checklists.subtitle')">
            <template #actions>
                <UiButton v-if="canManage" variant="primary" data-test="create" @click="openCreate">{{ t('checklists.create') }}</UiButton>
            </template>
        </UiPageHeader>
        <CatalogNav active="checklists" />

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('checklists.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('checklists.empty')" :text="canManage ? t('checklists.emptyText') : t('checklists.emptyReadOnly')" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('checklists.title')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong></template>
            <template #cell-kind="{ row }">{{ t(`checklists.kinds.${row.kind}`) }}</template>
            <template #cell-type="{ row }">{{ typeName(row.device_type_id) }}</template>
            <template #cell-status="{ row }"><UiPill v-if="latest(row)" :tone="tone(latest(row).status)">v{{ latest(row).version }} · {{ t(`checklists.status.${latest(row).status}`) }}</UiPill></template>
            <template #cell-actions="{ row }"><UiButton data-test="open" @click="router.push({ name: 'checklist', params: { id: row.id } })">{{ t('checklists.open') }}</UiButton></template>
        </UiTable>

        <UiDialog :open="creating" :title="t('checklists.createTitle')" @close="creating = false">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="create">
                <UiInput v-model="form.name" :label="t('checklists.name')" required :error="err('name')" />
                <UiSelect v-model="form.kind" :label="t('checklists.kind')" :options="KINDS.map((k) => ({ value: k, label: t(`checklists.kinds.${k}`) }))" />
                <UiSelect v-model="form.device_type_id" :label="t('checklists.deviceType')" :options="types.map((x) => ({ value: x.id, label: x.name }))" />
                <p v-if="err('device_type_id')" role="alert" class="text-sm text-[var(--danger,#b91c1c)]">{{ err('device_type_id') }}</p>
            </form>
            <template #footer>
                <UiButton @click="creating = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" :disabled="!form.name.trim() || !form.device_type_id" data-test="save-create" @click="create">{{ t('common.create') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

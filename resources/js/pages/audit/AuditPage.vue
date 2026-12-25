<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api } from '../../api/client';
import UiButton from '../../components/ui/UiButton.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface AuditRow extends Record<string, unknown> {
    id: string;
    event: string;
    label: string;
    actor: string | null;
    subject_type: string | null;
    subject_id: string | null;
    properties: Record<string, unknown> | null;
    ip: string | null;
    created_at: string;
}
interface Page {
    data: AuditRow[];
    meta: { current_page: number; last_page: number; total: number };
    event_types: { value: string; label: string }[];
}

const { t, d } = useI18n();

const filters = reactive({ actor: '', event: '', from: '', to: '', subject_id: '' });
const page = ref(1);
const rows = ref<AuditRow[]>([]);
const total = ref(0);
const lastPage = ref(1);
const eventTypes = ref<{ value: string; label: string }[]>([]);
const loading = ref(true);
const failed = ref(false);

function queryString(withPage: boolean): string {
    const q = new URLSearchParams();
    for (const [k, v] of Object.entries(filters)) if (v) q.set(k, v);
    if (withPage) q.set('page', String(page.value));
    return q.toString();
}

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const res = await api<Page>('GET', `/api/v1/audit-events?${queryString(true)}`);
        rows.value = res.data;
        total.value = res.meta.total;
        lastPage.value = res.meta.last_page;
        eventTypes.value = res.event_types;
    } catch {
        failed.value = true;
        rows.value = [];
    } finally {
        loading.value = false;
    }
}

function apply() {
    page.value = 1;
    void load();
}
function reset() {
    Object.assign(filters, { actor: '', event: '', from: '', to: '', subject_id: '' });
    apply();
}
function go(delta: number) {
    page.value = Math.min(Math.max(1, page.value + delta), lastPage.value);
    void load();
}

const exportHref = computed(() => `/api/v1/audit-events/export?${queryString(false)}`);
const eventOptions = computed(() => [{ value: '', label: t('audit.allEvents') }, ...eventTypes.value]);
const columns = computed(() => [
    { key: 'created_at', label: t('audit.colTime') },
    { key: 'label', label: t('audit.colEvent') },
    { key: 'actor', label: t('audit.colUser') },
    { key: 'subject', label: t('audit.colObject') },
    { key: 'ip', label: t('audit.colIp') },
]);

function subject(row: AuditRow): string {
    return row.subject_type ? `${row.subject_type.split('\\').pop()} ${row.subject_id ?? ''}`.trim() : '–';
}

onMounted(load);
</script>

<template>
    <section>
        <UiPageHeader :title="t('audit.title')" :subtitle="t('audit.subtitle')">
            <template #actions>
                <a :href="exportHref" download data-test="export"><UiButton>{{ t('audit.export') }}</UiButton></a>
            </template>
        </UiPageHeader>

        <form class="mb-6 grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] items-end gap-3" @submit.prevent="apply">
            <UiInput v-model="filters.actor" :label="t('audit.filterUser')" />
            <UiSelect v-model="filters.event" :label="t('audit.filterEvent')" :options="eventOptions" />
            <UiInput v-model="filters.from" type="date" :label="t('audit.filterFrom')" />
            <UiInput v-model="filters.to" type="date" :label="t('audit.filterTo')" />
            <UiInput v-model="filters.subject_id" :label="t('audit.filterObject')" />
            <div class="flex gap-2">
                <UiButton type="submit" variant="primary">{{ t('audit.apply') }}</UiButton>
                <UiButton @click="reset">{{ t('audit.reset') }}</UiButton>
            </div>
        </form>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <p v-else-if="failed" role="alert">{{ t('auth.genericError') }}</p>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('audit.empty')" :text="t('audit.emptyText')" />
        <template v-else>
            <UiTable :columns="columns" :rows="rows" row-key="id" :caption="t('audit.title')">
                <template #cell-created_at="{ row }">{{ d(new Date(row.created_at), 'short') }}</template>
                <template #cell-actor="{ row }">{{ row.actor ?? '–' }}</template>
                <template #cell-subject="{ row }">{{ subject(row) }}</template>
                <template #cell-ip="{ row }">{{ row.ip ?? '–' }}</template>
            </UiTable>
            <nav class="mt-4 flex items-center justify-between gap-3" :aria-label="t('audit.pagination')">
                <span class="text-sm text-[var(--muted)]">{{ t('audit.count', { n: total }) }}</span>
                <span class="flex items-center gap-2">
                    <UiButton :disabled="page <= 1" @click="go(-1)">{{ t('audit.previous') }}</UiButton>
                    <span class="text-sm" data-test="page">{{ t('audit.pageOf', { page, last: lastPage }) }}</span>
                    <UiButton :disabled="page >= lastPage" @click="go(1)">{{ t('audit.next') }}</UiButton>
                </span>
            </nav>
        </template>
    </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface Grant extends Record<string, unknown> {
    id: string; status: 'requested' | 'approved' | 'denied' | 'revoked' | 'expired'; requested_by: string; reason: string;
    ticket: string | null; duration_minutes: number; expires_at: string | null;
}

/** Mandantenseite des Support-Zugriffs: Anfragen der Plattformverwaltung freigeben, ablehnen, widerrufen. */
const { t, d } = useI18n();
const toast = useToastStore();
const rows = ref<Grant[]>([]);
const loading = ref(true);
const failed = ref(false);
const approving = ref<Grant | null>(null);
const minutes = ref('');

const columns = computed(() => [
    { key: 'requested_by', label: t('support.colRequester') },
    { key: 'reason', label: t('support.colReason') },
    { key: 'duration', label: t('support.colDuration') },
    { key: 'status', label: t('support.colStatus') },
    { key: 'actions', label: t('support.colActions') },
]);
const tone = (g: Grant) => ({ requested: 'soon', approved: 'ok', denied: 'lock', revoked: 'lock', expired: 'na' })[g.status] as 'soon' | 'ok' | 'lock' | 'na';

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        rows.value = (await api<{ data: Grant[] }>('GET', '/api/v1/support-access')).data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

async function act(path: string, body: unknown, done: string): Promise<boolean> {
    try {
        await api('POST', path, body);
        toast.push(done, 'ok');
        await load();
        return true;
    } catch (e) {
        toast.push(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t('auth.genericError'), 'error');
        return false;
    }
}

function openApprove(g: Grant) {
    approving.value = g;
    minutes.value = String(g.duration_minutes);
}
async function approve() {
    const g = approving.value!;
    if (await act(`/api/v1/support-access/${g.id}/approve`, { duration_minutes: Number(minutes.value) || null }, t('support.approved'))) approving.value = null;
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('support.title')" :subtitle="t('support.subtitle')" />
        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('support.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('support.empty')" :text="t('support.emptyText')" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('support.title')">
            <template #cell-reason="{ row }">{{ row.reason }}<span v-if="row.ticket" class="block text-sm text-[var(--muted)]">{{ t('support.ticket') }}: {{ row.ticket }}</span></template>
            <template #cell-duration="{ row }">{{ t('support.minutes', { n: row.duration_minutes }) }}</template>
            <template #cell-status="{ row }">
                <UiPill :tone="tone(row)">{{ t('support.status.' + row.status) }}</UiPill>
                <span v-if="row.status === 'approved' && row.expires_at" class="block text-sm text-[var(--muted)]">{{ t('support.until', { date: d(new Date(row.expires_at), 'short') }) }}</span>
            </template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <template v-if="row.status === 'requested'">
                        <UiButton variant="primary" data-test="approve" @click="openApprove(row)">{{ t('support.approve') }}</UiButton>
                        <UiButton data-test="deny" @click="act(`/api/v1/support-access/${row.id}/deny`, undefined, t('support.denied'))">{{ t('support.deny') }}</UiButton>
                    </template>
                    <UiButton v-if="row.status === 'approved'" variant="danger" data-test="revoke" @click="act(`/api/v1/support-access/${row.id}/revoke`, undefined, t('support.revoked'))">{{ t('support.revoke') }}</UiButton>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="approving !== null" :title="t('support.approveTitle')" @close="approving = null">
            <p class="m-0 mb-3">{{ approving?.reason }}</p>
            <UiInput v-model="minutes" type="number" :label="t('support.approveMinutes')" />
            <template #footer>
                <UiButton @click="approving = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" data-test="confirm-approve" @click="approve">{{ t('support.approve') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

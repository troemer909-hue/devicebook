<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';
import { api } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import UiButton from '../../components/ui/UiButton.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';

interface Row { id: string; reference: string; title: string; status: string; priority: string; device_name: string | null; created_at: string }

/** Serviceanfragen (DB-083): Liste mit Filtern nach Status und Priorität. */
const { t, d } = useI18n();
const auth = useAuthStore();
const rows = ref<Row[]>([]);
const loading = ref(true);
const failed = ref(false);
const filter = reactive({ status: '', priority: '' });
const STATUSES = ['new', 'in_review', 'scheduled', 'in_progress', 'waiting_customer', 'waiting_parts', 'completed', 'closed', 'rejected'];
const tone = (s: string) => (['completed', 'closed'].includes(s) ? 'ok' : s === 'rejected' ? 'lock' : s.startsWith('waiting') ? 'soon' : 'svc') as 'ok' | 'lock' | 'soon' | 'svc';
const canCreate = computed(() => auth.can('service.create'));

async function load() {
    loading.value = true;
    failed.value = false;
    const p = new URLSearchParams();
    for (const [k, v] of Object.entries(filter)) if (v) p.set(k, v);
    try { rows.value = (await api<{ data: Row[] }>('GET', `/api/v1/service-requests${p.toString() ? `?${p}` : ''}`)).data; } catch { failed.value = true; } finally { loading.value = false; }
}
onMounted(load);
watch(filter, load);
</script>

<template>
    <section>
        <UiPageHeader :title="t('svc.title')" :subtitle="t('svc.subtitle')">
            <template #actions><RouterLink v-if="canCreate" to="/service/neu" class="inline-flex min-h-11 items-center rounded-lg px-4 font-medium" style="background: var(--accent, #2563eb); color: #fff" data-test="new">{{ t('svc.new') }}</RouterLink></template>
        </UiPageHeader>
        <div class="mb-4 flex flex-wrap gap-3">
            <UiSelect v-model="filter.status" :label="t('svc.status')" :options="[{ value: '', label: t('svc.all') }, ...STATUSES.map((s) => ({ value: s, label: t(`svc.statuses.${s}`) }))]" data-test="f-status" />
            <UiSelect v-model="filter.priority" :label="t('svc.priority')" :options="[{ value: '', label: t('svc.all') }, ...['low', 'normal', 'high', 'urgent'].map((p) => ({ value: p, label: t(`svc.priorities.${p}`) }))]" data-test="f-priority" />
        </div>
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('svc.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('svc.empty')" :text="t('svc.emptyText')" />
        <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
            <li v-for="r in rows" :key="r.id" class="rounded-lg border p-3" style="border-color: var(--line3)" data-test="row">
                <RouterLink :to="`/service/${r.id}`" class="font-semibold">{{ r.reference }} · {{ r.title }}</RouterLink>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm"><UiPill :tone="tone(r.status)">{{ t(`svc.statuses.${r.status}`) }}</UiPill><span>{{ t(`svc.priorities.${r.priority}`) }}</span><span v-if="r.device_name">{{ r.device_name }}</span><span>{{ d(new Date(r.created_at), 'short') }}</span></div>
            </li>
        </ul>
    </section>
</template>

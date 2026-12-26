<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';
import { api } from '../api/client';
import { useAuthStore } from '../stores/auth';
import UiCard from '../components/ui/UiCard.vue';
import UiEmptyState from '../components/ui/UiEmptyState.vue';
import UiPageHeader from '../components/ui/UiPageHeader.vue';
import UiPill from '../components/ui/UiPill.vue';
import UiSelect from '../components/ui/UiSelect.vue';
import UiButton from '../components/ui/UiButton.vue';
import { OPERATING_STATUSES } from './devices/status';

interface Counts {
    devices_registered: number; devices_active: number; devices_blocked: number; devices_fault: number; devices_unclear: number; deadlines_soon: number; deadlines_overdue: number;
    appointments: number; service_requests: number | null; warranties_expiring: number | null; instruments_soon?: number; instruments_overdue?: number;
}
interface Summary { scope: 'service' | 'customer'; counts: Counts; appointment_days: number }
interface Deadline { id: string; device_id: string; device_name: string | null; kind: string; status: 'soon' | 'overdue'; due_on: string | null; days_remaining: number | null; task_id: string | null }
interface Appointment { id: string; kind: string; title: string; planned_for: string; device_id: string; device_name: string | null }
interface DeviceRow { id: string; name: string; serial_number: string | null; site_name: string | null; status: string }
interface Named { id: string; name: string }

const { t } = useI18n();
const auth = useAuthStore();
const loading = ref(true);
const failed = ref(false);
const summary = ref<Summary | null>(null);
const deadlines = ref<Deadline[]>([]);
const appointments = ref<Appointment[]>([]);
const blocked = ref<DeviceRow[]>([]);
const faults = ref<DeviceRow[]>([]);
const sites = ref<Named[]>([]);
const manufacturers = ref<Named[]>([]);
const types = ref<Named[]>([]);
const filter = reactive({ site_id: '', manufacturer_id: '', device_type_id: '', status: '' });

const query = computed(() => {
    const p = new URLSearchParams();
    for (const [k, v] of Object.entries(filter)) if (v) p.set(k, v);
    const s = p.toString();
    return s ? `?${s}` : '';
});
const withQuery = (path: string, extra = '') => `${path}${query.value}${extra ? (query.value ? '&' : '?') + extra : ''}`;
const filtered = computed(() => Object.values(filter).some(Boolean));

async function load() {
    if (!auth.can('devices.view')) { loading.value = false; return; }
    loading.value = true;
    failed.value = false;
    try {
        const [s, d, a, b, f] = await Promise.all([
            api<{ data: Summary }>('GET', withQuery('/api/v1/dashboard')),
            api<{ data: Deadline[] }>('GET', withQuery('/api/v1/dashboard/deadlines', 'limit=8')),
            api<{ data: Appointment[] }>('GET', withQuery('/api/v1/dashboard/appointments', 'limit=8')),
            api<{ data: DeviceRow[] }>('GET', withQuery('/api/v1/dashboard/devices', 'limit=5&status=blocked')),
            api<{ data: DeviceRow[] }>('GET', withQuery('/api/v1/dashboard/devices', 'limit=5&status=fault')),
        ]);
        summary.value = s.data; deadlines.value = d.data; appointments.value = a.data; blocked.value = b.data; faults.value = f.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

/** Filterlisten: Kundenbenutzer dürfen den Katalog nicht lesen, dann bleibt die Auswahl leer. */
async function loadFilters() {
    if (!auth.can('devices.view')) return;
    const list = (path: string) => api<{ data: Named[] }>('GET', path).then((r) => r.data).catch(() => [] as Named[]);
    [sites.value, manufacturers.value, types.value] = await Promise.all([list('/api/v1/sites'), list('/api/v1/catalog/manufacturers'), list('/api/v1/catalog/device-types')]);
}

onMounted(() => { void loadFilters(); void load(); });
watch(() => ({ ...filter }), () => { void load(); });

const opts = (all: string, rows: Named[]) => [{ value: '', label: all }, ...rows.map((r) => ({ value: r.id, label: r.name }))];
const statusOptions = computed(() => [{ value: '', label: t('dashboard.allStatuses') }, ...OPERATING_STATUSES.map((s) => ({ value: s, label: t(`devices.status.${s}`) }))]);
/** Link auf die gefilterte Geräteliste; Standort, Hersteller und Typ des Dashboards werden übernommen, der Kachelstatus überschreibt den Statusfilter. */
function devices(extra: Record<string, string>) {
    const q: Record<string, string> = {};
    for (const k of ['site_id', 'manufacturer_id', 'device_type_id'] as const) if (filter[k]) q[k] = filter[k];
    if (filter.status) q.operating_status = filter.status;
    return { name: 'devices', query: { ...q, ...extra } };
}
const tiles = computed(() => {
    const c = summary.value?.counts;
    if (!c) return [];
    return [
        { key: 'active', to: devices({ operating_status: 'active' }), value: c.devices_active, tone: 'ok' as const, hint: t('dashboard.ofRegistered', { n: c.devices_registered }) },
        { key: 'overdue', to: devices({ deadline_status: 'overdue' }), value: c.deadlines_overdue, tone: 'over' as const },
        { key: 'soon', to: devices({ deadline_status: 'soon' }), value: c.deadlines_soon, tone: 'soon' as const },
        { key: 'blocked', to: devices({ operating_status: 'blocked' }), value: c.devices_blocked, tone: 'lock' as const },
        { key: 'fault', to: devices({ operating_status: 'fault' }), value: c.devices_fault, tone: 'over' as const },
        { key: 'appointments', to: { name: 'calendar' }, value: c.appointments, tone: 'svc' as const, hint: t('dashboard.nextDays', { n: summary.value?.appointment_days ?? 14 }) },
        { key: 'serviceRequests', to: '/service', value: c.service_requests, tone: 'svc' as const },
        { key: 'warranties', to: '/garantien', value: c.warranties_expiring, tone: 'soon' as const },
        ...(c.instruments_overdue !== undefined ? [{ key: 'instruments', value: (c.instruments_overdue ?? 0) + (c.instruments_soon ?? 0), tone: 'soon' as const, hint: t('dashboard.instrumentsOverdue', { n: c.instruments_overdue ?? 0 }) }] : []),
    ];
});
const dueText = (d: Deadline) => (d.days_remaining === null ? (d.due_on ?? '–') : d.days_remaining < 0 ? t('dashboard.daysOverdue', { n: -d.days_remaining }) : t('dashboard.inDays', { n: d.days_remaining }));
function reset() { Object.assign(filter, { site_id: '', manufacturer_id: '', device_type_id: '', status: '' }); }
</script>

<template>
    <section class="flex flex-col gap-4" data-test="dashboard">
        <UiPageHeader :title="t('dashboard.title')" :subtitle="summary?.scope === 'customer' ? t('dashboard.subtitleCustomer') : t('dashboard.subtitleService')" />

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4" data-test="filters">
            <UiSelect v-model="filter.site_id" :label="t('dashboard.site')" :options="opts(t('dashboard.allSites'), sites)" data-test="filter-site" />
            <UiSelect v-model="filter.manufacturer_id" :label="t('dashboard.manufacturer')" :options="opts(t('dashboard.allManufacturers'), manufacturers)" data-test="filter-manufacturer" />
            <UiSelect v-model="filter.device_type_id" :label="t('dashboard.deviceType')" :options="opts(t('dashboard.allTypes'), types)" data-test="filter-type" />
            <UiSelect v-model="filter.status" :label="t('dashboard.status')" :options="statusOptions" data-test="filter-status" />
        </div>
        <div v-if="filtered"><UiButton variant="ghost" data-test="reset" @click="reset">{{ t('dashboard.resetFilters') }}</UiButton></div>

        <p v-if="loading && !summary" role="status" data-test="loading">{{ t('common.loading') }}</p>
        <UiEmptyState v-else-if="failed" :title="t('dashboard.loadFailed')" :text="t('dashboard.loadFailedText')">
            <UiButton variant="secondary" data-test="retry" @click="load">{{ t('dashboard.retry') }}</UiButton>
        </UiEmptyState>

        <template v-else-if="summary">
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4" data-test="tiles">
                <UiCard v-for="tile in tiles" :key="tile.key" :data-test="`tile-${tile.key}`">
                    <p class="m-0 text-sm text-[var(--muted)]">
                        <RouterLink v-if="tile.to" :to="tile.to" class="underline" data-test="tile-link">{{ t(`dashboard.tiles.${tile.key}`) }}</RouterLink>
                        <template v-else>{{ t(`dashboard.tiles.${tile.key}`) }}</template>
                    </p>
                    <p v-if="tile.value !== null" class="m-0 mt-1 text-3xl font-bold" data-test="tile-value"><UiPill :tone="tile.tone">{{ tile.value }}</UiPill></p>
                    <p v-else class="m-0 mt-1 text-sm" data-test="tile-na">{{ t('dashboard.notAvailable') }}</p>
                    <p v-if="tile.hint" class="m-0 text-xs text-[var(--muted)]">{{ tile.hint }}</p>
                </UiCard>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <UiCard :title="t('dashboard.deadlines')" data-test="deadlines">
                    <UiEmptyState v-if="deadlines.length === 0" :title="t('dashboard.noDeadlines')" />
                    <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                        <li v-for="d in deadlines" :key="d.id" class="flex flex-wrap items-center justify-between gap-2" data-test="deadline-row">
                            <span>
                                <RouterLink :to="d.task_id ? { name: 'task', params: { id: d.task_id } } : { name: 'device', params: { id: d.device_id } }" class="font-medium underline">{{ d.device_name ?? '–' }}</RouterLink>
                                <span class="text-sm text-[var(--muted)]"> · {{ t(`dashboard.kinds.${d.kind}`) }}</span>
                            </span>
                            <UiPill :tone="d.status === 'overdue' ? 'over' : 'soon'">{{ dueText(d) }}</UiPill>
                        </li>
                    </ul>
                </UiCard>

                <UiCard :title="t('dashboard.appointmentsTitle')" data-test="appointments">
                    <UiEmptyState v-if="appointments.length === 0" :title="t('dashboard.noAppointments')" />
                    <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                        <li v-for="a in appointments" :key="a.id" class="flex flex-wrap items-center justify-between gap-2" data-test="appointment-row">
                            <RouterLink :to="{ name: 'task', params: { id: a.id } }" class="font-medium underline">{{ a.title }}</RouterLink>
                            <span class="text-sm text-[var(--muted)]">{{ a.planned_for }} · {{ a.device_name }}</span>
                        </li>
                    </ul>
                </UiCard>

                <UiCard :title="t('dashboard.blockedTitle')" data-test="blocked">
                    <UiEmptyState v-if="blocked.length === 0" :title="t('dashboard.noBlocked')" />
                    <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                        <li v-for="d in blocked" :key="d.id" data-test="blocked-row"><RouterLink :to="{ name: 'device', params: { id: d.id } }" class="font-medium underline">{{ d.name }}</RouterLink><span class="text-sm text-[var(--muted)]"> · {{ d.site_name }}</span></li>
                    </ul>
                </UiCard>

                <UiCard :title="t('dashboard.faultTitle')" data-test="faults">
                    <UiEmptyState v-if="faults.length === 0" :title="t('dashboard.noFaults')" />
                    <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                        <li v-for="d in faults" :key="d.id" data-test="fault-row"><RouterLink :to="{ name: 'device', params: { id: d.id } }" class="font-medium underline">{{ d.name }}</RouterLink><span class="text-sm text-[var(--muted)]"> · {{ d.site_name }}</span></li>
                    </ul>
                </UiCard>
            </div>
        </template>
    </section>
</template>

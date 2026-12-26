<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';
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

interface Item {
    id: string; kind: 'maintenance' | 'inspection'; title: string; date: string | null; planned_for: string | null; due_on: string | null; overdue: boolean;
    device_name: string | null; site_name: string | null; organization_name: string | null; assignee_id: string | null; assignee_name: string | null;
}
interface Named { id: string; name: string }
type View = 'month' | 'week' | 'list';

const { t, locale } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();

const view = ref<View>('month');
const anchor = ref(startOfDay(new Date()));
const items = ref<Item[]>([]);
const loading = ref(true);
const failed = ref(false);
const organizations = ref<Named[]>([]);
const sites = ref<Named[]>([]);
const filter = reactive({ organization_id: '', site_id: '', assignee_id: '' });
const canManage = computed(() => auth.can('maintenance.manage'));

const moving = ref<Item | null>(null);
const moveDate = ref('');
const moveError = ref('');

function startOfDay(d: Date) { return new Date(d.getFullYear(), d.getMonth(), d.getDate()); }
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const addDays = (d: Date, n: number) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
const mondayOf = (d: Date) => addDays(d, -((d.getDay() + 6) % 7));

/** Sichtbare Tage: Monatsraster beginnt am Montag der ersten Woche, die Wochenansicht zeigt sieben Tage. */
const days = computed<Date[]>(() => {
    if (view.value === 'week') return Array.from({ length: 7 }, (_, i) => addDays(mondayOf(anchor.value), i));
    if (view.value === 'month') {
        const first = new Date(anchor.value.getFullYear(), anchor.value.getMonth(), 1);
        const last = new Date(anchor.value.getFullYear(), anchor.value.getMonth() + 1, 0);
        const start = mondayOf(first);
        const n = Math.ceil((((last.getTime() - start.getTime()) / 86400000) + 1) / 7) * 7;
        return Array.from({ length: n }, (_, i) => addDays(start, i));
    }
    return [];
});
const range = computed(() => (view.value === 'list' ? null : { from: iso(days.value[0]), to: iso(days.value[days.value.length - 1]) }));
const title = computed(() => {
    const f = (o: Intl.DateTimeFormatOptions, d: Date) => new Intl.DateTimeFormat(locale.value, o).format(d);
    if (view.value === 'month') return f({ month: 'long', year: 'numeric' }, anchor.value);
    if (view.value === 'week') return `${f({ day: 'numeric', month: 'short' }, days.value[0])} – ${f({ day: 'numeric', month: 'short', year: 'numeric' }, days.value[6])}`;
    return t('calendar.allOpen');
});
const weekdays = computed(() => days.value.slice(0, 7).map((d) => new Intl.DateTimeFormat(locale.value, { weekday: 'short' }).format(d)));
const byDay = computed(() => {
    const m = new Map<string, Item[]>();
    for (const i of items.value) if (i.date) m.set(i.date, [...(m.get(i.date) ?? []), i]);
    return m;
});
const todayIso = iso(new Date());
const dayLabel = (d: Date) => new Intl.DateTimeFormat(locale.value, { weekday: 'long', day: 'numeric', month: 'long' }).format(d);
const technicians = computed(() => {
    const m = new Map<string, string>();
    for (const i of items.value) if (i.assignee_id && i.assignee_name) m.set(i.assignee_id, i.assignee_name);
    if (filter.assignee_id && !m.has(filter.assignee_id)) m.set(filter.assignee_id, filter.assignee_id);
    return [...m].map(([id, name]) => ({ id, name }));
});

async function load() {
    loading.value = true;
    failed.value = false;
    const p = new URLSearchParams();
    if (range.value) { p.set('from', range.value.from); p.set('to', range.value.to); }
    for (const [k, v] of Object.entries(filter)) if (v) p.set(k, v);
    try {
        items.value = (await api<{ data: Item[] }>('GET', `/api/v1/calendar${p.toString() ? `?${p}` : ''}`)).data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
async function loadFilters() {
    const list = (path: string) => api<{ data: Named[] }>('GET', path).then((r) => r.data).catch(() => [] as Named[]);
    [organizations.value, sites.value] = await Promise.all([list('/api/v1/organizations'), list('/api/v1/sites')]);
}
onMounted(() => { void loadFilters(); void load(); });
watch([view, anchor, () => ({ ...filter })], () => { void load(); });

function step(dir: -1 | 1) {
    const a = anchor.value;
    anchor.value = view.value === 'week' ? addDays(a, 7 * dir) : new Date(a.getFullYear(), a.getMonth() + dir, 1);
}
function today() { anchor.value = startOfDay(new Date()); }

function openMove(i: Item) { moving.value = i; moveDate.value = i.planned_for ?? ''; moveError.value = ''; }
async function saveMove() {
    if (!moving.value) return;
    try {
        await api('PATCH', `/api/v1/maintenance-tasks/${moving.value.id}`, { planned_for: moveDate.value || null });
        toast.push(t('calendar.moved'), 'ok');
        moving.value = null;
        await load();
    } catch (e) {
        moveError.value = e instanceof ApiError && e.status === 422 ? t('calendar.moveInvalid') : t('auth.genericError');
    }
}
const opts = (all: string, rows: Named[]) => [{ value: '', label: all }, ...rows.map((r) => ({ value: r.id, label: r.name }))];
</script>

<template>
    <section class="flex flex-col gap-4" data-test="calendar">
        <UiPageHeader :title="t('calendar.title')" :subtitle="t('calendar.subtitle')" />

        <div class="flex flex-wrap items-end gap-3">
            <div role="group" :aria-label="t('calendar.viewLabel')" class="flex gap-1" data-test="views">
                <UiButton v-for="v in (['month', 'week', 'list'] as View[])" :key="v" :variant="view === v ? 'primary' : 'secondary'" :aria-pressed="view === v" :data-test="`view-${v}`" @click="view = v">{{ t(`calendar.view.${v}`) }}</UiButton>
            </div>
            <div v-if="view !== 'list'" class="flex items-center gap-1">
                <UiButton variant="secondary" :aria-label="t('calendar.prev')" data-test="prev" @click="step(-1)">‹</UiButton>
                <UiButton variant="secondary" data-test="today" @click="today">{{ t('calendar.today') }}</UiButton>
                <UiButton variant="secondary" :aria-label="t('calendar.next')" data-test="next" @click="step(1)">›</UiButton>
            </div>
            <h2 class="m-0 text-lg font-semibold" aria-live="polite" data-test="range-title">{{ title }}</h2>
        </div>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-3" data-test="filters">
            <UiSelect v-model="filter.organization_id" :label="t('calendar.customer')" :options="opts(t('calendar.allCustomers'), organizations)" data-test="filter-customer" />
            <UiSelect v-model="filter.site_id" :label="t('calendar.site')" :options="opts(t('calendar.allSites'), sites)" data-test="filter-site" />
            <UiSelect v-if="canManage" v-model="filter.assignee_id" :label="t('calendar.technician')" :options="opts(t('calendar.allTechnicians'), technicians)" data-test="filter-technician" />
        </div>
        <p v-if="!canManage" class="m-0 text-sm text-[var(--muted)]" data-test="own-only">{{ t('calendar.ownOnly') }}</p>
        <p class="m-0 text-sm text-[var(--muted)]" data-test="deadline-note">{{ t('calendar.deadlineNote') }}</p>

        <p v-if="loading && items.length === 0" role="status">{{ t('common.loading') }}</p>
        <UiEmptyState v-else-if="failed" :title="t('calendar.loadFailed')"><UiButton variant="secondary" data-test="retry" @click="load">{{ t('dashboard.retry') }}</UiButton></UiEmptyState>

        <template v-else>
            <template v-if="view !== 'list'">
                <div class="hidden grid-cols-7 gap-1 text-center text-sm font-semibold text-[var(--muted)] md:grid" aria-hidden="true"><span v-for="w in weekdays" :key="w">{{ w }}</span></div>
                <ol class="m-0 grid list-none grid-cols-1 gap-1 p-0 md:grid-cols-7" data-test="grid">
                    <li v-for="d in days" :key="iso(d)" :class="['min-h-20 rounded-lg border border-[var(--border)] p-2', iso(d) === todayIso ? 'ring-2 ring-[var(--accent)]' : '', view === 'month' && d.getMonth() !== anchor.getMonth() ? 'opacity-50' : '']" :data-day="iso(d)">
                        <p class="m-0 text-xs text-[var(--muted)]"><span class="md:hidden">{{ dayLabel(d) }}</span><span class="hidden md:inline">{{ d.getDate() }}</span></p>
                        <ul class="m-0 flex list-none flex-col gap-1 p-0">
                            <li v-for="i in byDay.get(iso(d)) ?? []" :key="i.id" class="text-sm" data-test="entry">
                                <RouterLink :to="{ name: 'task', params: { id: i.id } }" class="font-medium underline">{{ i.title }}</RouterLink>
                                <span class="text-xs text-[var(--muted)]"> · {{ i.device_name }}</span>
                                <UiPill :tone="i.overdue ? 'over' : i.kind === 'inspection' ? 'svc' : 'ok'">{{ t(`calendar.kind.${i.kind}`) }}</UiPill>
                                <UiButton v-if="canManage" variant="ghost" :aria-label="t('calendar.moveFor', { title: i.title })" data-test="move" @click="openMove(i)">{{ t('calendar.move') }}</UiButton>
                            </li>
                        </ul>
                    </li>
                </ol>
                <p v-if="items.length === 0" class="m-0 text-[var(--muted)]" data-test="empty">{{ t('calendar.empty') }}</p>
            </template>

            <template v-else>
                <UiEmptyState v-if="items.length === 0" :title="t('calendar.empty')" data-test="empty" />
                <ul v-else class="m-0 flex list-none flex-col gap-2 p-0" data-test="list">
                    <li v-for="i in items" :key="i.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--border)] p-3" data-test="entry">
                        <span>
                            <RouterLink :to="{ name: 'task', params: { id: i.id } }" class="font-medium underline">{{ i.title }}</RouterLink>
                            <span class="text-sm text-[var(--muted)]"> · {{ i.device_name }} · {{ i.site_name ?? i.organization_name }}<template v-if="i.assignee_name"> · {{ i.assignee_name }}</template></span>
                        </span>
                        <span class="flex items-center gap-2">
                            <UiPill :tone="i.overdue ? 'over' : 'na'">{{ i.date ?? t('calendar.noDate') }}</UiPill>
                            <UiPill :tone="i.kind === 'inspection' ? 'svc' : 'ok'">{{ t(`calendar.kind.${i.kind}`) }}</UiPill>
                            <UiButton v-if="canManage" variant="ghost" :aria-label="t('calendar.moveFor', { title: i.title })" data-test="move" @click="openMove(i)">{{ t('calendar.move') }}</UiButton>
                        </span>
                    </li>
                </ul>
            </template>
        </template>

        <UiDialog :open="moving !== null" :title="t('calendar.moveTitle')" @close="moving = null">
            <form novalidate class="flex flex-col gap-3" @submit.prevent="saveMove">
                <p class="m-0">{{ moving?.title }}</p>
                <UiInput v-model="moveDate" type="date" :label="t('calendar.newDate')" :error="moveError" data-test="move-date" />
                <p class="m-0 text-sm text-[var(--muted)]" data-test="move-note">{{ t('calendar.moveNote', { due: moving?.due_on ?? '–' }) }}</p>
            </form>
            <template #footer>
                <UiButton @click="moving = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" data-test="move-save" @click="saveMove">{{ t('common.save') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import DynamicFieldForm, { type FieldDef, type FieldValues, type GroupDef } from '../../components/catalog/DynamicFieldForm.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTabs from '../../components/ui/UiTabs.vue';
import { operatingTone } from './status';

interface Device {
    id: string; organization_id: string; organization_name: string; site_id: string | null; site_name: string | null; room_id: string | null; department_id: string | null;
    device_type_id: string; device_type_name: string; device_type_version_id: string; device_model_name: string | null; manufacturer_name: string | null;
    name: string; serial_number: string | null; inventory_number: string | null; purchased_on: string | null; commissioned_on: string | null;
    operating_status: string; values: FieldValues; incomplete: boolean; decommissioned_on: string | null; decommission_reason: string | null;
    assignments: { site_id: string | null; valid_from: string; valid_until: string | null }[];
    status_events: { status: string; previous_status: string | null; reason: string | null; user_name: string | null; occurred_at: string }[];
}
interface Named { id: string; name: string; organization_id?: string }

const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const route = useRoute();
const router = useRouter();

const device = ref<Device | null>(null);
const fields = ref<FieldDef[]>([]);
const groups = ref<GroupDef[]>([]);
const sites = ref<Named[]>([]);
const rooms = ref<Named[]>([]);
const departments = ref<Named[]>([]);
const loading = ref(true);
const failed = ref(false);
const tab = ref('overview');
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
const editable = computed(() => auth.can('devices.manage') && !device.value?.decommissioned_on);
const canDecommission = computed(() => auth.can('devices.decommission') && !device.value?.decommissioned_on);

const TABS = ['overview', 'master', 'technical', 'components', 'documents', 'history', 'installation'];
const tabs = computed(() => TABS.map((id) => ({ id, label: t(`devices.tabs.${id}`) })));

const master = reactive({ name: '', serial_number: '', inventory_number: '', purchased_on: '', commissioned_on: '', site_id: '', room_id: '', department_id: '' });
const values = ref<FieldValues>({});

function fill(d: Device) {
    Object.assign(master, {
        name: d.name, serial_number: d.serial_number ?? '', inventory_number: d.inventory_number ?? '', purchased_on: d.purchased_on ?? '', commissioned_on: d.commissioned_on ?? '',
        site_id: d.site_id ?? '', room_id: d.room_id ?? '', department_id: d.department_id ?? '',
    });
    values.value = { ...d.values };
}
async function loadPlace(siteId: string) {
    if (!siteId) { rooms.value = []; departments.value = []; return; }
    try {
        const [r, dp] = await Promise.all([api<{ data: Named[] }>('GET', `/api/v1/sites/${siteId}/rooms`), api<{ data: Named[] }>('GET', `/api/v1/sites/${siteId}/departments`)]);
        rooms.value = r.data; departments.value = dp.data;
    } catch { rooms.value = []; departments.value = []; }
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        device.value = (await api<{ data: Device }>('GET', `/api/v1/devices/${route.params.id}`)).data;
        fill(device.value);
        const version = (await api<{ data: { fields: FieldDef[]; groups: GroupDef[] } }>('GET', `/api/v1/catalog/device-type-versions/${device.value.device_type_version_id}`)).data;
        fields.value = version.fields; groups.value = version.groups;
        sites.value = (await api<{ data: Named[] }>('GET', '/api/v1/sites')).data.filter((s) => s.organization_id === device.value!.organization_id);
        await loadPlace(master.site_id);
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);
watch(() => master.site_id, (id, old) => {
    if (old === undefined || id === old) return;
    master.room_id = ''; master.department_id = '';
    void loadPlace(id);
});

async function save(body: Record<string, unknown>) {
    errors.value = {};
    try {
        device.value = (await api<{ data: Device }>('PATCH', `/api/v1/devices/${device.value!.id}`, body)).data;
        fill(device.value);
        toast.push(t('common.saved'), 'ok');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(t('auth.genericError'), 'error');
    }
}
const saveMaster = () => save({
    name: master.name, serial_number: master.serial_number || null, inventory_number: master.inventory_number || null, purchased_on: master.purchased_on || null,
    commissioned_on: master.commissioned_on || null, site_id: master.site_id || null, room_id: master.room_id || null, department_id: master.department_id || null,
});
const saveValues = () => save({ values: values.value });

const decommissioning = ref(false);
const dec = reactive({ date: new Date().toISOString().slice(0, 10), reason: '' });
async function decommission() {
    errors.value = {};
    try {
        device.value = (await api<{ data: Device }>('POST', `/api/v1/devices/${device.value!.id}/decommission`, { ...dec })).data;
        decommissioning.value = false;
        toast.push(t('devices.decommissioned'), 'ok');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(t('auth.genericError'), 'error');
    }
}
const fmt = (iso: string) => new Date(iso).toLocaleString(auth.user?.locale ?? 'de');
const shown = (f: FieldDef) => {
    const v = values.value[f.key];
    if (v === undefined || v === null || v === '') return t('common.none');
    if (Array.isArray(v)) return v.join(', ');
    if (typeof v === 'boolean') return v ? t('devices.yes') : t('devices.no');
    return f.unit ? `${v} ${f.unit}` : String(v);
};
</script>

<template>
    <section>
        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed || !device" role="alert" class="flex items-center gap-3">
            <span>{{ t('devices.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
            <UiButton @click="router.push({ name: 'devices' })">{{ t('devices.backToList') }}</UiButton>
        </div>
        <template v-else>
            <UiPageHeader :title="device.name" :subtitle="[device.device_type_name, device.manufacturer_name, device.serial_number].filter(Boolean).join(' · ')">
                <template #actions>
                    <UiPill :tone="operatingTone(device.operating_status)" data-test="operating">{{ t(`devices.status.${device.operating_status}`) }}</UiPill>
                    <UiPill tone="na" data-test="deadline">{{ t('devices.deadline.not_assessable') }}</UiPill>
                    <UiButton v-if="canDecommission" data-test="decommission" @click="decommissioning = true">{{ t('devices.decommission') }}</UiButton>
                </template>
            </UiPageHeader>
            <p v-if="device.decommissioned_on" role="status" class="rounded border border-[var(--border)] p-3" data-test="decommissioned">
                {{ t('devices.decommissionedOn', { date: device.decommissioned_on }) }} — {{ device.decommission_reason }}
            </p>
            <p v-if="device.incomplete" role="status" class="text-[var(--muted)]" data-test="incomplete">{{ t('devices.incompleteHint') }}</p>

            <UiTabs v-model="tab" :tabs="tabs" :label="t('devices.tabsLabel')" />

            <div v-if="tab === 'overview'" class="mt-4 grid gap-4 md:grid-cols-2" role="tabpanel" data-test="panel-overview">
                <div class="rounded border border-[var(--border)] p-4">
                    <h2 class="mt-0 text-base">{{ t('devices.location') }}</h2>
                    <p class="m-0">{{ device.organization_name }}<br>{{ device.site_name ?? t('common.none') }}</p>
                </div>
                <div class="rounded border border-[var(--border)] p-4">
                    <h2 class="mt-0 text-base">{{ t('devices.deadlines') }}</h2>
                    <p class="m-0 text-[var(--muted)]" data-test="deadlines-empty">{{ t('devices.deadlinesEmpty') }}</p>
                </div>
                <div class="rounded border border-[var(--border)] p-4">
                    <h2 class="mt-0 text-base">{{ t('devices.tabs.components') }}</h2>
                    <p class="m-0 text-[var(--muted)]">{{ t('devices.componentsEmpty') }}</p>
                </div>
                <div class="rounded border border-[var(--border)] p-4">
                    <h2 class="mt-0 text-base">{{ t('devices.tabs.history') }}</h2>
                    <ul class="m-0 list-none p-0" data-test="history">
                        <li v-for="(e, i) in [...device.status_events].reverse()" :key="i">{{ fmt(e.occurred_at) }} · {{ t(`devices.status.${e.status}`) }}<span v-if="e.reason"> — {{ e.reason }}</span></li>
                    </ul>
                </div>
            </div>

            <form v-else-if="tab === 'master'" novalidate class="mt-4 flex max-w-xl flex-col gap-4" role="tabpanel" data-test="panel-master" @submit.prevent="saveMaster">
                <UiInput v-model="master.name" :label="t('devices.colName')" :disabled="!editable" :error="err('name')" data-test="name" />
                <UiInput v-model="master.serial_number" :label="t('devices.serialNumber')" :disabled="!editable" :error="err('serial_number')" data-test="serial" />
                <UiInput v-model="master.inventory_number" :label="t('devices.inventoryNumber')" :disabled="!editable" :error="err('inventory_number')" data-test="inventory" />
                <UiInput v-model="master.purchased_on" type="date" :label="t('devices.purchasedOn')" :disabled="!editable" :error="err('purchased_on')" />
                <UiInput v-model="master.commissioned_on" type="date" :label="t('devices.commissionedOn')" :disabled="!editable" :error="err('commissioned_on')" />
                <UiSelect v-model="master.site_id" :label="t('devices.site')" :disabled="!editable" :options="[{ value: '', label: t('common.none') }, ...sites.map((s) => ({ value: s.id, label: s.name }))]" data-test="site" />
                <p v-if="err('site_id')" role="alert" class="m-0 text-sm text-[var(--danger)]">{{ err('site_id') }}</p>
                <UiSelect v-model="master.room_id" :label="t('devices.room')" :disabled="!editable || !master.site_id" :options="[{ value: '', label: t('common.none') }, ...rooms.map((s) => ({ value: s.id, label: s.name }))]" />
                <UiSelect v-model="master.department_id" :label="t('devices.department')" :disabled="!editable || !master.site_id" :options="[{ value: '', label: t('common.none') }, ...departments.map((s) => ({ value: s.id, label: s.name }))]" />
                <div v-if="editable"><UiButton variant="primary" type="submit" data-test="save-master">{{ t('common.save') }}</UiButton></div>
                <p v-else class="m-0 text-[var(--muted)]" data-test="readonly">{{ t('devices.readOnly') }}</p>
            </form>

            <div v-else-if="tab === 'technical'" class="mt-4" role="tabpanel" data-test="panel-technical">
                <template v-if="editable">
                    <DynamicFieldForm v-model="values" :fields="fields" :groups="groups" :errors="errors" />
                    <div class="mt-4"><UiButton variant="primary" data-test="save-values" @click="saveValues">{{ t('common.save') }}</UiButton></div>
                </template>
                <dl v-else class="m-0 grid max-w-xl grid-cols-[auto_1fr] gap-x-6 gap-y-2" data-test="values-readonly">
                    <template v-for="f in fields" :key="f.id"><dt class="text-[var(--muted)]">{{ f.label }}</dt><dd class="m-0">{{ shown(f) }}</dd></template>
                </dl>
            </div>

            <div v-else-if="tab === 'history'" class="mt-4" role="tabpanel" data-test="panel-history">
                <h2 class="text-base">{{ t('devices.assignments') }}</h2>
                <ul class="list-none p-0">
                    <li v-for="(a, i) in device.assignments" :key="i">{{ fmt(a.valid_from) }} — {{ a.valid_until ? fmt(a.valid_until) : t('devices.current') }}: {{ sites.find((s) => s.id === a.site_id)?.name ?? t('common.none') }}</li>
                </ul>
            </div>

            <UiEmptyState v-else :title="t(`devices.tabs.${tab}`)" :text="t('devices.tabSoon')" data-test="panel-empty" />

            <UiDialog :open="decommissioning" :title="t('devices.decommission')" @close="decommissioning = false">
                <div class="flex flex-col gap-4">
                    <UiInput v-model="dec.date" type="date" :label="t('devices.decommissionDate')" :error="err('date')" data-test="dec-date" />
                    <UiInput v-model="dec.reason" :label="t('devices.decommissionReason')" :error="err('reason')" data-test="dec-reason" />
                </div>
                <template #footer>
                    <UiButton @click="decommissioning = false">{{ t('common.cancel') }}</UiButton>
                    <UiButton variant="primary" :disabled="!dec.reason.trim() || !dec.date" data-test="dec-confirm" @click="decommission">{{ t('devices.decommission') }}</UiButton>
                </template>
            </UiDialog>
        </template>
    </section>
</template>

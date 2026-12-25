<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { LOCALES } from '../../i18n';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface Tenant extends Record<string, unknown> {
    id: string; name: string; slug: string; status: 'active' | 'suspended'; operating_mode: 'service' | 'own_operation';
    license: { plan: string; valid: boolean; expires_at: string | null } | null;
}
interface Grant { id: string; status: string; reason: string; expires_at: string | null }

/** Mandantenverwaltung der Plattformverwaltung: nur Verwaltungsdaten, Support-Zugriff nur mit Freigabe des Mandanten. */
const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const router = useRouter();

const rows = ref<Tenant[]>([]);
const loading = ref(true);
const failed = ref(false);
const canRequest = computed(() => auth.can('platform.request_support'));

const columns = computed(() => [
    { key: 'name', label: t('tenants.colName') },
    { key: 'status', label: t('tenants.colStatus') },
    { key: 'mode', label: t('tenants.colMode') },
    { key: 'license', label: t('tenants.colLicense') },
    { key: 'actions', label: t('tenants.colActions') },
]);
const languageOptions = LOCALES.map((l) => ({ value: l, label: l.toUpperCase() }));
const modeOptions = computed(() => [{ value: 'service', label: t('tenants.modeService') }, { value: 'own_operation', label: t('tenants.modeOwn') }]);
const planOptions = computed(() => [{ value: '', label: t('tenants.planNone') }, { value: 'basis', label: t('tenants.planBasis') }, { value: 'voll', label: t('tenants.planVoll') }]);
const planOptionsRequired = computed(() => planOptions.value.slice(1));

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        rows.value = (await api<{ data: Tenant[] }>('GET', '/api/v1/platform/tenants')).data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

const licenseLabel = (tn: Tenant) => (tn.license === null ? t('tenants.licenseNone') : t(tn.license.valid ? 'tenants.licenseValid' : 'tenants.licenseExpired', { plan: tn.license.plan }));
const messageFor = (e: unknown) => (e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t('auth.genericError'));

async function run(call: () => Promise<unknown>, done: string): Promise<boolean> {
    try {
        await call();
        toast.push(done, 'ok');
        await load();
        return true;
    } catch (e) {
        toast.push(messageFor(e), 'error');
        return false;
    }
}

// --- Anlegen
const creating = ref(false);
const form = reactive({ name: '', default_locale: 'de', operating_mode: 'service', plan: '', admin_name: '', admin_email: '' });
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
function openCreate() {
    Object.assign(form, { name: '', default_locale: 'de', operating_mode: 'service', plan: '', admin_name: '', admin_email: '' });
    errors.value = {};
    creating.value = true;
}
async function create() {
    errors.value = {};
    try {
        await api('POST', '/api/v1/platform/tenants', { ...form, plan: form.plan || null });
        creating.value = false;
        toast.push(t('tenants.createdDone'), 'ok');
        await load();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    }
}

// --- Lizenz
const licensing = ref<Tenant | null>(null);
const license = reactive({ plan: 'voll', expires_at: '' });
function openLicense(tn: Tenant) {
    licensing.value = tn;
    license.plan = tn.license?.plan ?? 'voll';
    license.expires_at = tn.license?.expires_at ? tn.license.expires_at.slice(0, 10) : '';
}
async function saveLicense() {
    const tn = licensing.value!;
    if (await run(() => api('PUT', `/api/v1/platform/tenants/${tn.id}/license`, { plan: license.plan, expires_at: license.expires_at || null }), t('tenants.licenseSaved'))) licensing.value = null;
}

// --- Support
const supporting = ref<Tenant | null>(null);
const grants = ref<Grant[]>([]);
const request = reactive({ reason: '', ticket: '', duration_minutes: '60' });
const requestErrors = ref<Record<string, string[]>>({});
async function openSupport(tn: Tenant) {
    supporting.value = tn;
    Object.assign(request, { reason: '', ticket: '', duration_minutes: '60' });
    requestErrors.value = {};
    await loadGrants();
}
async function loadGrants() {
    grants.value = (await api<{ data: Grant[] }>('GET', `/api/v1/platform/tenants/${supporting.value!.id}/support-access`).catch(() => ({ data: [] }))).data;
}
async function sendRequest() {
    requestErrors.value = {};
    try {
        await api('POST', `/api/v1/platform/tenants/${supporting.value!.id}/support-access`, { reason: request.reason, ticket: request.ticket || null, duration_minutes: Number(request.duration_minutes) });
        toast.push(t('tenants.requested'), 'ok');
        await loadGrants();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) requestErrors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    }
}
async function enter(g: Grant) {
    try {
        await auth.enterSupport(supporting.value!.id, g.id);
        toast.push(t('tenants.entered'), 'ok');
        supporting.value = null;
        await router.push({ name: 'dashboard' });
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
const usable = (g: Grant) => g.status === 'approved' && g.expires_at !== null && new Date(g.expires_at) > new Date();
</script>

<template>
    <section>
        <UiPageHeader :title="t('tenants.title')" :subtitle="t('tenants.subtitle')">
            <template #actions><UiButton variant="primary" data-test="create" @click="openCreate">{{ t('tenants.create') }}</UiButton></template>
        </UiPageHeader>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('tenants.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('tenants.empty')" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('tenants.title')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong><br /><span class="text-sm text-[var(--muted)]">{{ row.slug }}</span></template>
            <template #cell-status="{ row }"><UiPill :tone="row.status === 'active' ? 'ok' : 'lock'">{{ row.status === 'active' ? t('tenants.active') : t('tenants.suspended') }}</UiPill></template>
            <template #cell-mode="{ row }">{{ row.operating_mode === 'service' ? t('tenants.modeService') : t('tenants.modeOwn') }}</template>
            <template #cell-license="{ row }">{{ licenseLabel(row) }}</template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <UiButton data-test="license" @click="openLicense(row)">{{ t('tenants.license') }}</UiButton>
                    <UiButton v-if="canRequest" data-test="support" @click="openSupport(row)">{{ t('tenants.support') }}</UiButton>
                    <UiButton
                        :variant="row.status === 'active' ? 'danger' : 'secondary'" data-test="status"
                        @click="run(() => api('POST', `/api/v1/platform/tenants/${row.id}/${row.status === 'active' ? 'suspend' : 'activate'}`), row.status === 'active' ? t('tenants.suspendedDone') : t('tenants.activatedDone'))"
                    >{{ row.status === 'active' ? t('tenants.suspend') : t('tenants.activate') }}</UiButton>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="creating" :title="t('tenants.createTitle')" @close="creating = false">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="create">
                <UiInput v-model="form.name" :label="t('tenants.name')" required :error="err('name')" />
                <UiSelect v-model="form.default_locale" :label="t('tenants.language')" :options="languageOptions" />
                <UiSelect v-model="form.operating_mode" :label="t('tenants.mode')" :options="modeOptions" />
                <UiSelect v-model="form.plan" :label="t('tenants.plan')" :options="planOptions" />
                <UiInput v-model="form.admin_name" :label="t('tenants.adminName')" required :error="err('admin_name')" />
                <UiInput v-model="form.admin_email" type="email" :label="t('tenants.adminEmail')" required :error="err('admin_email')" />
            </form>
            <template #footer>
                <UiButton @click="creating = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" data-test="save-create" @click="create">{{ t('tenants.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="licensing !== null" :title="t('tenants.licenseTitle')" @close="licensing = null">
            <div class="flex flex-col gap-4">
                <UiSelect v-model="license.plan" :label="t('tenants.plan')" :options="planOptionsRequired" />
                <UiInput v-model="license.expires_at" type="date" :label="t('tenants.licenseExpires')" />
            </div>
            <template #footer>
                <UiButton @click="licensing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" data-test="save-license" @click="saveLicense">{{ t('tenants.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="supporting !== null" :title="t('tenants.supportTitle')" @close="supporting = null">
            <form novalidate class="flex flex-col gap-3" @submit.prevent="sendRequest">
                <UiInput v-model="request.reason" :label="t('tenants.reason')" required :error="requestErrors.reason?.[0]" />
                <UiInput v-model="request.ticket" :label="t('tenants.ticket')" />
                <UiInput v-model="request.duration_minutes" type="number" :label="t('tenants.duration')" :error="requestErrors.duration_minutes?.[0]" />
                <div><UiButton type="submit" variant="primary" data-test="send-request">{{ t('tenants.send') }}</UiButton></div>
            </form>
            <h3 class="mb-2 mt-6 text-base font-semibold">{{ t('tenants.grants') }}</h3>
            <p v-if="grants.length === 0" class="m-0 text-[var(--muted)]">{{ t('tenants.noGrants') }}</p>
            <ul v-else class="m-0 list-none p-0">
                <li v-for="g in grants" :key="g.id" class="flex items-center justify-between gap-2 py-1">
                    <span>{{ g.reason }} <em class="text-sm text-[var(--muted)]">({{ t('support.status.' + g.status) }})</em></span>
                    <UiButton v-if="usable(g)" variant="primary" data-test="enter" @click="enter(g)">{{ t('tenants.enter') }}</UiButton>
                </li>
            </ul>
            <template #footer><UiButton @click="supporting = null">{{ t('common.close') }}</UiButton></template>
        </UiDialog>
    </section>
</template>

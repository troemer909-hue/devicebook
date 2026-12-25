<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { LOCALES } from '../../i18n';
import { useAuthStore } from '../../stores/auth';
import { useOrganizationStore } from '../../stores/organizations';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiCheckbox from '../../components/ui/UiCheckbox.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface Site extends Record<string, unknown> {
    id: string; organization_id: string; name: string; code: string | null; street: string | null; postal_code: string | null; city: string | null;
    country: string; timezone: string; holiday_calendar: string | null; content_language: string; responsibles?: { id: string; name: string }[];
}
interface Child { id: string; name: string }
interface Person { id: string; name: string; email: string }

const { t } = useI18n();
const auth = useAuthStore();
const orgs = useOrganizationStore();
const toast = useToastStore();

const rows = ref<Site[]>([]);
const loading = ref(true);
const failed = ref(false);
const canManage = computed(() => auth.can('sites.manage'));
const canAssign = computed(() => auth.can('sites.view_all') && canManage.value);
const canCreate = computed(() => canAssign.value);

// Ein Kunde ausgewählt (Kundenumschalter) filtert die Liste; sonst alle zugänglichen Standorte
const visible = computed(() => (orgs.activeId ? rows.value.filter((s) => s.organization_id === orgs.activeId) : rows.value));
const orgName = (id: string) => orgs.items.find((o) => o.id === id)?.name ?? '';
const orgOptions = computed(() => orgs.items.map((o) => ({ value: o.id, label: o.name })));
const languageOptions = LOCALES.map((l) => ({ value: l, label: l.toUpperCase() }));
const showOrg = computed(() => orgs.items.length > 1);

const columns = computed(() => [
    { key: 'name', label: t('sites.colName') },
    ...(showOrg.value ? [{ key: 'org', label: t('sites.colCustomer') }] : []),
    { key: 'city', label: t('sites.colCity') },
    { key: 'timezone', label: t('sites.colTimezone') },
    { key: 'actions', label: t('sites.colActions') },
]);

function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
async function load() {
    loading.value = true;
    failed.value = false;
    try {
        if (!orgs.loaded) await orgs.load().catch(() => undefined);
        rows.value = (await api<{ data: Site[] }>('GET', '/api/v1/sites')).data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

// --- Anlegen / Bearbeiten
const editing = ref<Site | 'new' | null>(null);
const blank = () => ({ organization_id: orgs.activeId ?? orgs.items[0]?.id ?? '', name: '', code: '', street: '', postal_code: '', city: '', timezone: 'Europe/Berlin', content_language: auth.user?.locale ?? 'de' });
const form = reactive(blank());
const errors = ref<Record<string, string[]>>({});
const saving = ref(false);
const err = (f: string) => errors.value[f]?.[0];

function openEdit(s: Site | 'new') {
    editing.value = s;
    errors.value = {};
    Object.assign(form, s === 'new' ? blank() : {
        organization_id: s.organization_id, name: s.name, code: s.code ?? '', street: s.street ?? '', postal_code: s.postal_code ?? '', city: s.city ?? '',
        timezone: s.timezone, content_language: s.content_language,
    });
}
async function save() {
    saving.value = true;
    errors.value = {};
    const body: Record<string, unknown> = {
        name: form.name, code: form.code || null, street: form.street || null, postal_code: form.postal_code || null, city: form.city || null,
        timezone: form.timezone, content_language: form.content_language,
    };
    try {
        if (editing.value === 'new') {
            await api('POST', '/api/v1/sites', { ...body, organization_id: form.organization_id });
            toast.push(t('sites.created'), 'ok');
        } else {
            await api('PATCH', `/api/v1/sites/${(editing.value as Site).id}`, body);
            toast.push(t('sites.saved'), 'ok');
        }
        editing.value = null;
        await load();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    } finally {
        saving.value = false;
    }
}

// --- Details: Räume, Abteilungen, Verantwortliche
const detail = ref<Site | null>(null);
const rooms = ref<Child[]>([]);
const departments = ref<Child[]>([]);
const people = ref<Person[]>([]);
const chosen = ref<string[]>([]);
const newRoom = ref('');
const newDepartment = ref('');

async function openDetail(s: Site) {
    detail.value = s;
    rooms.value = [];
    departments.value = [];
    people.value = [];
    newRoom.value = '';
    newDepartment.value = '';
    chosen.value = (s.responsibles ?? []).map((r) => r.id);
    try {
        const [r, d] = await Promise.all([
            api<{ data: Child[] }>('GET', `/api/v1/sites/${s.id}/rooms`),
            api<{ data: Child[] }>('GET', `/api/v1/sites/${s.id}/departments`),
        ]);
        rooms.value = r.data;
        departments.value = d.data;
        if (canAssign.value && auth.can('organizations.view')) {
            people.value = (await api<{ data: Person[] }>('GET', `/api/v1/organizations/${s.organization_id}/responsibles`).catch(() => ({ data: [] as Person[] }))).data;
        }
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
async function addChild(kind: 'rooms' | 'departments') {
    const model = kind === 'rooms' ? newRoom : newDepartment;
    try {
        const created = (await api<{ data: Child }>('POST', `/api/v1/sites/${detail.value!.id}/${kind}`, { name: model.value })).data;
        (kind === 'rooms' ? rooms : departments).value.push(created);
        model.value = '';
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
async function removeChild(kind: 'rooms' | 'departments', c: Child) {
    try {
        await api('DELETE', `/api/v1/${kind}/${c.id}`);
        const list = kind === 'rooms' ? rooms : departments;
        list.value = list.value.filter((x) => x.id !== c.id);
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
function toggle(id: string, on: boolean) {
    chosen.value = on ? [...chosen.value, id] : chosen.value.filter((x) => x !== id);
}
async function saveResponsibles() {
    try {
        const updated = (await api<{ data: Site }>('PUT', `/api/v1/sites/${detail.value!.id}/responsibles`, { user_ids: chosen.value })).data;
        detail.value = { ...detail.value!, responsibles: updated.responsibles };
        toast.push(t('sites.responsiblesSaved'), 'ok');
        await load();
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}

// --- Löschen
const removing = ref<Site | null>(null);
async function remove() {
    try {
        await api('DELETE', `/api/v1/sites/${removing.value!.id}`);
        toast.push(t('sites.deleted'), 'ok');
        removing.value = null;
        detail.value = null;
        await load();
    } catch (e) {
        toast.push(messageFor(e), 'error');
        removing.value = null;
    }
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('sites.title')" :subtitle="t('sites.subtitle')">
            <template #actions>
                <UiButton v-if="canCreate" variant="primary" data-test="create" @click="openEdit('new')">{{ t('sites.create') }}</UiButton>
            </template>
        </UiPageHeader>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('sites.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="visible.length === 0" :title="t('sites.empty')" :text="canCreate ? t('sites.emptyText') : t('sites.emptyReadOnly')" />
        <UiTable v-else :columns="columns" :rows="visible" row-key="id" :caption="t('sites.title')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong><span v-if="row.code" class="ml-2 text-sm text-[var(--muted)]">{{ row.code }}</span></template>
            <template #cell-org="{ row }">{{ orgName(row.organization_id) }}</template>
            <template #cell-city="{ row }">{{ row.city ?? t('common.none') }}</template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <UiButton data-test="detail" @click="openDetail(row)">{{ t('sites.detail') }}</UiButton>
                    <UiButton v-if="canManage" data-test="edit" @click="openEdit(row)">{{ t('common.edit') }}</UiButton>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="editing !== null" :title="editing === 'new' ? t('sites.createTitle') : t('sites.editTitle')" @close="editing = null">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="save">
                <UiSelect v-if="editing === 'new'" v-model="form.organization_id" :label="t('sites.customer')" :options="orgOptions" data-test="organization" />
                <UiInput v-model="form.name" :label="t('sites.name')" required :error="err('name')" />
                <UiInput v-model="form.code" :label="t('sites.code')" :error="err('code')" />
                <UiInput v-model="form.street" :label="t('sites.street')" :error="err('street')" />
                <div class="grid grid-cols-[8rem_1fr] gap-3">
                    <UiInput v-model="form.postal_code" :label="t('sites.postalCode')" :error="err('postal_code')" />
                    <UiInput v-model="form.city" :label="t('sites.city')" :error="err('city')" />
                </div>
                <UiInput v-model="form.timezone" :label="t('sites.timezone')" :hint="t('sites.timezoneHint')" :error="err('timezone')" data-test="timezone" />
                <UiSelect v-model="form.content_language" :label="t('sites.contentLanguage')" :options="languageOptions" />
            </form>
            <template #footer>
                <UiButton @click="editing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" :disabled="!form.name.trim()" data-test="save" @click="save">{{ t('common.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="detail !== null" :title="detail?.name ?? ''" @close="detail = null">
            <template v-if="detail">
                <p class="m-0 text-[var(--muted)]">{{ [detail.street, [detail.postal_code, detail.city].filter(Boolean).join(' ')].filter(Boolean).join(', ') || t('common.none') }} · {{ detail.country }} · {{ detail.timezone }}</p>

                <h3 class="mb-2 mt-6 text-base font-semibold">{{ t('sites.rooms') }}</h3>
                <p v-if="rooms.length === 0" class="m-0 text-[var(--muted)]" data-test="no-rooms">{{ t('sites.noRooms') }}</p>
                <ul v-else class="m-0 list-none p-0" data-test="rooms">
                    <li v-for="r in rooms" :key="r.id" class="flex items-center justify-between py-1">
                        {{ r.name }}<UiButton v-if="canManage" data-test="remove-room" @click="removeChild('rooms', r)">{{ t('common.delete') }}</UiButton>
                    </li>
                </ul>
                <form v-if="canManage" novalidate class="mt-2 flex items-end gap-2" @submit.prevent="addChild('rooms')">
                    <UiInput v-model="newRoom" :label="t('sites.roomName')" data-test="room-name" />
                    <UiButton type="submit" :disabled="!newRoom.trim()" data-test="add-room">{{ t('common.create') }}</UiButton>
                </form>

                <h3 class="mb-2 mt-6 text-base font-semibold">{{ t('sites.departments') }}</h3>
                <p v-if="departments.length === 0" class="m-0 text-[var(--muted)]" data-test="no-departments">{{ t('sites.noDepartments') }}</p>
                <ul v-else class="m-0 list-none p-0" data-test="departments">
                    <li v-for="d in departments" :key="d.id" class="flex items-center justify-between py-1">
                        {{ d.name }}<UiButton v-if="canManage" data-test="remove-department" @click="removeChild('departments', d)">{{ t('common.delete') }}</UiButton>
                    </li>
                </ul>
                <form v-if="canManage" novalidate class="mt-2 flex items-end gap-2" @submit.prevent="addChild('departments')">
                    <UiInput v-model="newDepartment" :label="t('sites.departmentName')" data-test="department-name" />
                    <UiButton type="submit" :disabled="!newDepartment.trim()" data-test="add-department">{{ t('common.create') }}</UiButton>
                </form>

                <h3 class="mb-2 mt-6 text-base font-semibold">{{ t('sites.responsibles') }}</h3>
                <template v-if="canAssign">
                    <p v-if="people.length === 0" class="m-0 text-[var(--muted)]">{{ t('sites.noPeople') }}</p>
                    <div v-else class="flex flex-col gap-1" data-test="people">
                        <UiCheckbox v-for="p in people" :key="p.id" :model-value="chosen.includes(p.id)" :label="`${p.name} (${p.email})`" @update:model-value="toggle(p.id, $event)" />
                    </div>
                    <div class="mt-2"><UiButton data-test="save-responsibles" @click="saveResponsibles">{{ t('sites.saveResponsibles') }}</UiButton></div>
                </template>
                <p v-else class="m-0" data-test="responsible-names">{{ (detail.responsibles ?? []).map((r) => r.name).join(', ') || t('common.none') }}</p>
            </template>
            <template #footer>
                <UiButton v-if="canAssign && detail" variant="danger" data-test="delete" @click="removing = detail">{{ t('common.delete') }}</UiButton>
                <UiButton @click="detail = null">{{ t('common.close') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="removing !== null" :title="t('sites.deleteTitle')" @close="removing = null">
            <p class="m-0">{{ t('sites.deleteText', { name: removing?.name ?? '' }) }}</p>
            <template #footer>
                <UiButton @click="removing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="danger" data-test="confirm-delete" @click="remove">{{ t('common.delete') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

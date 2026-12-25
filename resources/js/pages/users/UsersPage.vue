<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { LOCALES, type AppLocale } from '../../i18n';
import { useAuthStore } from '../../stores/auth';
import { useOrganizationStore } from '../../stores/organizations';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiCheckbox from '../../components/ui/UiCheckbox.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface RoleRef { id: string; key: string | null; name: string }
interface UserRow extends Record<string, unknown> {
    id: string; name: string; email: string; status: 'active' | 'invited' | 'disabled'; locked: boolean;
    organization_scope: 'all' | 'assigned'; organization_ids: string[] | null; roles: RoleRef[];
}
interface RoleOption { id: string; key: string | null; name: string; assignable: boolean }

const { t } = useI18n();
const auth = useAuthStore();
const orgs = useOrganizationStore();
const toast = useToastStore();

const rows = ref<UserRow[]>([]);
const roles = ref<RoleOption[]>([]);
const loading = ref(true);
const failed = ref(false);
const canManage = computed(() => auth.can('users.manage'));
const mayAssignAll = computed(() => auth.user?.organization_scope === 'all');

const columns = computed(() => [
    { key: 'name', label: t('users.colName') },
    { key: 'role', label: t('users.colRole') },
    { key: 'status', label: t('users.colStatus') },
    { key: 'customers', label: t('users.colCustomers') },
    ...(canManage.value ? [{ key: 'actions', label: t('users.colActions') }] : []),
]);
const roleOptions = computed(() => roles.value.filter((r) => r.assignable).map((r) => ({ value: r.key ?? r.id, label: r.name })));
const languageOptions = LOCALES.map((l) => ({ value: l, label: l.toUpperCase() }));
const scopeOptions = computed(() => [
    ...(mayAssignAll.value ? [{ value: 'all', label: t('users.scopeAll') }] : []),
    { value: 'assigned', label: t('users.scopeAssigned') },
]);

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const [users, roleList] = await Promise.all([
            api<{ data: UserRow[] }>('GET', '/api/v1/users'),
            canManage.value ? api<{ data: RoleOption[] }>('GET', '/api/v1/users/roles') : Promise.resolve({ data: [] as RoleOption[] }),
            orgs.loaded ? Promise.resolve() : orgs.load().catch(() => undefined),
        ]);
        rows.value = users.data;
        roles.value = roleList.data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

const statusTone = (u: UserRow) => (u.status === 'disabled' ? 'lock' : u.locked ? 'over' : u.status === 'invited' ? 'soon' : 'ok');
const statusLabel = (u: UserRow) => (u.status === 'active' && u.locked ? t('users.statusLocked') : t(`users.status${u.status[0].toUpperCase()}${u.status.slice(1)}`));
const roleLabel = (u: UserRow) => u.roles.map((r) => r.name).join(', ') || t('common.none');
function customersLabel(u: UserRow): string {
    if (u.organization_ids === null) return t('users.allCustomers');
    if (u.organization_ids.length === 0) return t('users.noCustomers');
    return u.organization_ids.map((id) => orgs.items.find((o) => o.id === id)?.name ?? id).join(', ');
}

function messageFor(e: unknown): string {
    if (e instanceof ApiError) {
        const first = Object.values(e.errors)[0]?.[0];
        return first ?? e.message;
    }
    return t('auth.genericError');
}

/** Führt eine Aktion aus, zeigt Erfolg bzw. Fehler und lädt die Liste neu. */
async function act(run: () => Promise<unknown>, successText: string): Promise<boolean> {
    try {
        await run();
        toast.push(successText, 'ok');
        await load();
        return true;
    } catch (e) {
        toast.push(messageFor(e), 'error');
        return false;
    }
}

// --- Einladen
const inviting = ref(false);
const invite = reactive({ name: '', email: '', locale: 'de' as AppLocale, role: '', scope: 'assigned', organization_ids: [] as string[] });
const inviteErrors = ref<Record<string, string[]>>({});
const submitting = ref(false);

function openInvite() {
    Object.assign(invite, { name: '', email: '', locale: auth.user?.locale ?? 'de', role: roleOptions.value[0]?.value ?? '', scope: mayAssignAll.value ? 'all' : 'assigned', organization_ids: [] });
    inviteErrors.value = {};
    inviting.value = true;
}
async function sendInvite() {
    submitting.value = true;
    inviteErrors.value = {};
    try {
        await api('POST', '/api/v1/users', { ...invite, organization_ids: invite.scope === 'all' ? [] : invite.organization_ids });
        inviting.value = false;
        toast.push(t('users.invited'), 'ok');
        await load();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) inviteErrors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    } finally {
        submitting.value = false;
    }
}
const err = (field: string) => inviteErrors.value[field]?.[0];

// --- Rolle ändern
const roleTarget = ref<UserRow | null>(null);
const newRole = ref('');
function openRole(u: UserRow) {
    roleTarget.value = u;
    newRole.value = u.roles[0]?.key ?? u.roles[0]?.id ?? '';
}
async function saveRole() {
    const u = roleTarget.value!;
    if (await act(() => api('PUT', `/api/v1/users/${u.id}/role`, { role: newRole.value }), t('users.roleChanged'))) roleTarget.value = null;
}

// --- Zuständigkeit
const respTarget = ref<UserRow | null>(null);
const resp = reactive({ scope: 'assigned', organization_ids: [] as string[] });
function openResp(u: UserRow) {
    respTarget.value = u;
    resp.scope = u.organization_scope;
    resp.organization_ids = [...(u.organization_ids ?? [])];
}
async function saveResp() {
    const u = respTarget.value!;
    const body = { scope: resp.scope, organization_ids: resp.scope === 'all' ? [] : resp.organization_ids };
    if (await act(() => api('PUT', `/api/v1/users/${u.id}/organizations`, body), t('users.responsibilitiesSaved'))) respTarget.value = null;
}

function toggleOrg(list: string[], id: string, on: boolean) {
    const i = list.indexOf(id);
    if (on && i < 0) list.push(id);
    if (!on && i >= 0) list.splice(i, 1);
}

// --- Sperren
const toggleBlock = (u: UserRow) =>
    act(() => api('POST', `/api/v1/users/${u.id}/${u.status === 'disabled' ? 'enable' : 'disable'}`), u.status === 'disabled' ? t('users.unblocked') : t('users.blocked'));
</script>

<template>
    <section>
        <UiPageHeader :title="t('users.title')" :subtitle="t('users.subtitle')">
            <template #actions>
                <UiButton v-if="canManage" variant="primary" data-test="invite" @click="openInvite">{{ t('users.invite') }}</UiButton>
            </template>
        </UiPageHeader>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('users.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('users.empty')" :text="canManage ? t('users.emptyText') : undefined" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('users.title')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong><br /><span class="text-sm text-[var(--muted)]">{{ row.email }}</span></template>
            <template #cell-role="{ row }">{{ roleLabel(row) }}</template>
            <template #cell-status="{ row }"><UiPill :tone="statusTone(row)">{{ statusLabel(row) }}</UiPill></template>
            <template #cell-customers="{ row }">{{ customersLabel(row) }}</template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <UiButton data-test="role" @click="openRole(row)">{{ t('users.changeRole') }}</UiButton>
                    <UiButton data-test="resp" @click="openResp(row)">{{ t('users.responsibilities') }}</UiButton>
                    <UiButton v-if="row.id !== auth.user?.id" :variant="row.status === 'disabled' ? 'secondary' : 'danger'" data-test="block" @click="toggleBlock(row)">
                        {{ row.status === 'disabled' ? t('users.unblock') : t('users.block') }}
                    </UiButton>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="inviting" :title="t('users.inviteTitle')" @close="inviting = false">
            <form id="invite-form" novalidate class="flex flex-col gap-4" @submit.prevent="sendInvite">
                <UiInput v-model="invite.name" :label="t('users.name')" required :error="err('name')" />
                <UiInput v-model="invite.email" type="email" :label="t('users.email')" required :error="err('email')" />
                <UiSelect v-model="invite.locale" :label="t('users.language')" :options="languageOptions" />
                <UiSelect v-model="invite.role" :label="t('users.role')" :options="roleOptions" />
                <p v-if="err('role')" role="alert" class="m-0 text-sm">{{ err('role') }}</p>
                <UiSelect v-model="invite.scope" :label="t('users.scope')" :options="scopeOptions" />
                <fieldset v-if="invite.scope === 'assigned'" class="m-0 border-0 p-0">
                    <legend class="ui-label">{{ t('users.customers') }}</legend>
                    <UiCheckbox v-for="o in orgs.items" :key="o.id" :model-value="invite.organization_ids.includes(o.id)" :label="o.name" @update:model-value="toggleOrg(invite.organization_ids, o.id, $event)" />
                    <p v-if="err('organization_ids')" role="alert" class="m-0 text-sm">{{ err('organization_ids') }}</p>
                </fieldset>
                <p v-if="err('scope')" role="alert" class="m-0 text-sm">{{ err('scope') }}</p>
            </form>
            <template #footer>
                <UiButton @click="inviting = false">{{ t('common.cancel') }}</UiButton>
                <UiButton type="submit" variant="primary" :loading="submitting" data-test="send-invite" @click="sendInvite">{{ t('users.inviteSend') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="roleTarget !== null" :title="t('users.changeRole')" @close="roleTarget = null">
            <UiSelect v-model="newRole" :label="t('users.role')" :options="roleOptions" />
            <template #footer>
                <UiButton @click="roleTarget = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" data-test="save-role" @click="saveRole">{{ t('users.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="respTarget !== null" :title="t('users.responsibilities')" @close="respTarget = null">
            <div class="flex flex-col gap-4">
                <UiSelect v-model="resp.scope" :label="t('users.scope')" :options="scopeOptions" />
                <fieldset v-if="resp.scope === 'assigned'" class="m-0 border-0 p-0">
                    <legend class="ui-label">{{ t('users.customers') }}</legend>
                    <UiCheckbox v-for="o in orgs.items" :key="o.id" :model-value="resp.organization_ids.includes(o.id)" :label="o.name" @update:model-value="toggleOrg(resp.organization_ids, o.id, $event)" />
                </fieldset>
            </div>
            <template #footer>
                <UiButton @click="respTarget = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" data-test="save-resp" @click="saveResp">{{ t('users.save') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

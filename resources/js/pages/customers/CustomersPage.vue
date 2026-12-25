<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { LOCALES } from '../../i18n';
import { useAuthStore } from '../../stores/auth';
import { useOrganizationStore } from '../../stores/organizations';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTable from '../../components/ui/UiTable.vue';

interface Customer extends Record<string, unknown> { id: string; name: string; type: string; default_locale: string | null; effective_locale: string }
interface Responsible { id: string; name: string; email: string; status: string; scope: string; roles: string[] }

const { t } = useI18n();
const auth = useAuthStore();
const orgs = useOrganizationStore();
const toast = useToastStore();

const rows = ref<Customer[]>([]);
const loading = ref(true);
const failed = ref(false);
const canManage = computed(() => auth.can('organizations.manage'));
const canInvite = computed(() => auth.can('users.manage'));
const canSeeUsers = computed(() => auth.can('users.view'));
// Im Eigenbetrieb gibt es genau einen Kunden; weitere kann man nicht anlegen
const ownOperation = computed(() => auth.user?.tenant?.operating_mode === 'own_operation');

const columns = computed(() => [
    { key: 'name', label: t('customers.colName') },
    { key: 'language', label: t('customers.colLanguage') },
    { key: 'actions', label: t('customers.colActions') },
]);
const languageOptions = computed(() => [{ value: '', label: t('customers.languageDefault') }, ...LOCALES.map((l) => ({ value: l, label: l.toUpperCase() }))]);

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        rows.value = (await api<{ data: Customer[] }>('GET', '/api/v1/organizations')).data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);

function messageFor(e: unknown): string {
    if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
    return t('auth.genericError');
}
/** Nach Änderungen auch den Kundenumschalter aktualisieren. */
async function refresh() {
    await Promise.all([load(), orgs.load().catch(() => undefined)]);
}

// --- Anlegen / Bearbeiten
const editing = ref<Customer | 'new' | null>(null);
const form = reactive({ name: '', default_locale: '' });
const errors = ref<Record<string, string[]>>({});
const saving = ref(false);
const err = (f: string) => errors.value[f]?.[0];

function openEdit(c: Customer | 'new') {
    editing.value = c;
    errors.value = {};
    Object.assign(form, c === 'new' ? { name: '', default_locale: '' } : { name: c.name, default_locale: c.default_locale ?? '' });
}
async function save() {
    saving.value = true;
    errors.value = {};
    const body = { name: form.name, default_locale: form.default_locale || null };
    try {
        if (editing.value === 'new') {
            await api('POST', '/api/v1/organizations', body);
            toast.push(t('customers.created'), 'ok');
        } else {
            await api('PATCH', `/api/v1/organizations/${(editing.value as Customer).id}`, body);
            toast.push(t('customers.saved'), 'ok');
        }
        editing.value = null;
        await refresh();
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) errors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    } finally {
        saving.value = false;
    }
}

// --- Details, Zuständige, Kundenadministrator
const detail = ref<Customer | null>(null);
const responsibles = ref<Responsible[]>([]);
const admin = reactive({ name: '', email: '' });
const adminErrors = ref<Record<string, string[]>>({});
const adminErr = (f: string) => adminErrors.value[f]?.[0];

async function openDetail(c: Customer) {
    detail.value = c;
    responsibles.value = [];
    Object.assign(admin, { name: '', email: '' });
    adminErrors.value = {};
    if (!canSeeUsers.value) return;
    try {
        responsibles.value = (await api<{ data: Responsible[] }>('GET', `/api/v1/organizations/${c.id}/responsibles`)).data;
    } catch (e) {
        toast.push(messageFor(e), 'error');
    }
}
async function inviteAdmin() {
    adminErrors.value = {};
    try {
        await api('POST', `/api/v1/organizations/${detail.value!.id}/admins`, { ...admin, locale: detail.value!.effective_locale });
        toast.push(t('customers.adminInvited'), 'ok');
        Object.assign(admin, { name: '', email: '' });
        await openDetail(detail.value!);
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) adminErrors.value = e.errors;
        else toast.push(messageFor(e), 'error');
    }
}

// --- Löschen
const removing = ref<Customer | null>(null);
async function remove() {
    try {
        await api('DELETE', `/api/v1/organizations/${removing.value!.id}`);
        toast.push(t('customers.deleted'), 'ok');
        removing.value = null;
        detail.value = null;
        await refresh();
    } catch (e) {
        toast.push(messageFor(e), 'error');
        removing.value = null;
    }
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('customers.title')" :subtitle="t('customers.subtitle')">
            <template #actions>
                <UiButton v-if="canManage && !ownOperation" variant="primary" data-test="create" @click="openEdit('new')">{{ t('customers.create') }}</UiButton>
            </template>
        </UiPageHeader>

        <p v-if="loading" role="status" class="text-[var(--muted)]">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3">
            <span>{{ t('customers.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton>
        </div>
        <UiEmptyState v-else-if="rows.length === 0" :title="t('customers.empty')" :text="canManage ? t('customers.emptyText') : t('customers.emptyReadOnly')" />
        <UiTable v-else :columns="columns" :rows="rows" row-key="id" :caption="t('customers.title')">
            <template #cell-name="{ row }"><strong>{{ row.name }}</strong></template>
            <template #cell-language="{ row }">{{ row.effective_locale.toUpperCase() }}</template>
            <template #cell-actions="{ row }">
                <span class="flex flex-wrap gap-2">
                    <UiButton data-test="detail" @click="openDetail(row)">{{ t('customers.detail') }}</UiButton>
                    <UiButton v-if="canManage" data-test="edit" @click="openEdit(row)">{{ t('common.edit') }}</UiButton>
                </span>
            </template>
        </UiTable>

        <UiDialog :open="editing !== null" :title="editing === 'new' ? t('customers.createTitle') : t('customers.editTitle')" @close="editing = null">
            <form novalidate class="flex flex-col gap-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('customers.name')" required :error="err('name')" />
                <UiSelect v-model="form.default_locale" :label="t('customers.language')" :options="languageOptions" />
            </form>
            <template #footer>
                <UiButton @click="editing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" :loading="saving" :disabled="!form.name.trim()" data-test="save" @click="save">{{ t('customers.save') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="detail !== null" :title="detail?.name ?? ''" @close="detail = null">
            <template v-if="detail">
                <h3 class="mb-2 mt-0 text-base font-semibold">{{ t('customers.responsibles') }}</h3>
                <p v-if="!canSeeUsers" class="ui-hint m-0">{{ t('common.none') }}</p>
                <p v-else-if="responsibles.length === 0" class="m-0 text-[var(--muted)]" data-test="no-responsibles">{{ t('customers.noResponsibles') }}</p>
                <ul v-else class="m-0 list-none p-0" data-test="responsibles">
                    <li v-for="r in responsibles" :key="r.id" class="py-1">{{ r.name }} <span class="text-sm text-[var(--muted)]">{{ r.email }}</span></li>
                </ul>

                <template v-if="canInvite">
                    <h3 class="mb-2 mt-6 text-base font-semibold">{{ t('customers.inviteAdmin') }}</h3>
                    <form novalidate class="flex flex-col gap-3" @submit.prevent="inviteAdmin">
                        <UiInput v-model="admin.name" :label="t('customers.adminName')" required :error="adminErr('name')" />
                        <UiInput v-model="admin.email" type="email" :label="t('customers.adminEmail')" required :error="adminErr('email')" />
                        <div><UiButton type="submit" variant="primary" :disabled="!admin.name || !admin.email" data-test="invite-admin">{{ t('customers.inviteAdmin') }}</UiButton></div>
                    </form>
                </template>
            </template>
            <template #footer>
                <UiButton v-if="canManage && !ownOperation && detail" variant="danger" data-test="delete" @click="removing = detail">{{ t('customers.delete') }}</UiButton>
                <UiButton @click="detail = null">{{ t('common.close') }}</UiButton>
            </template>
        </UiDialog>

        <UiDialog :open="removing !== null" :title="t('customers.deleteTitle')" @close="removing = null">
            <p class="m-0">{{ t('customers.deleteText', { name: removing?.name ?? '' }) }}</p>
            <template #footer>
                <UiButton @click="removing = null">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="danger" data-test="confirm-delete" @click="remove">{{ t('customers.delete') }}</UiButton>
            </template>
        </UiDialog>
    </section>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';

interface Row { id: string; organization_id: string; name: string | null; email: string | null; purpose: string | null; state: 'active' | 'expired' | 'revoked'; expires_at: string }

/** Externe Prüfer mit Zeitzugang (DB-099): einladen, Ablauf sehen, sofort widerrufen. */
const { t, d } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const rows = ref<Row[]>([]);
const orgs = ref<{ id: string; name: string }[]>([]);
const loading = ref(true);
const failed = ref(false);
const errors = ref<Record<string, string[]>>({});
const form = reactive({ organization_id: '', name: '', email: '', expires_at: '', purpose: '' });
const manage = computed(() => auth.can('users.manage'));
const err = (k: string) => errors.value[k]?.[0];
const tone = (s: string) => (s === 'active' ? 'ok' : s === 'expired' ? 'na' : 'lock') as 'ok' | 'na' | 'lock';

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        rows.value = (await api<{ data: Row[] }>('GET', '/api/v1/temporary-access')).data;
        if (manage.value) orgs.value = (await api<{ data: { id: string; name: string }[] }>('GET', '/api/v1/organizations')).data;
    } catch { failed.value = true; } finally { loading.value = false; }
}
async function invite() {
    errors.value = {};
    try {
        await api('POST', '/api/v1/temporary-access', { ...form, expires_at: form.expires_at ? new Date(form.expires_at).toISOString() : '', purpose: form.purpose || null });
        toast.push(t('tmp.invited'), 'ok');
        Object.assign(form, { name: '', email: '', expires_at: '', purpose: '' });
        await load();
    } catch (e) { if (e instanceof ApiError) errors.value = e.errors; toast.push(t('tmp.inviteFailed'), 'error'); }
}
async function revoke(r: Row) {
    try { await api('POST', `/api/v1/temporary-access/${r.id}/revoke`, { reason: t('tmp.revokeReason') }); toast.push(t('tmp.revoked'), 'ok'); await load(); } catch { toast.push(t('auth.genericError'), 'error'); }
}
onMounted(load);
</script>

<template>
    <section>
        <UiPageHeader :title="t('tmp.title')" :subtitle="t('tmp.subtitle')" />
        <form v-if="manage" class="mb-6 flex max-w-xl flex-col gap-3" data-test="invite-form" @submit.prevent="invite">
            <UiSelect v-model="form.organization_id" :label="t('tmp.organization')" :error="err('organization_id')" :options="[{ value: '', label: t('common.none') }, ...orgs.map((o) => ({ value: o.id, label: o.name }))]" data-test="org" />
            <UiInput v-model="form.name" :label="t('tmp.name')" :error="err('name')" data-test="name" />
            <UiInput v-model="form.email" type="email" :label="t('tmp.email')" :error="err('email')" data-test="email" />
            <UiInput v-model="form.expires_at" type="datetime-local" :label="t('tmp.expires')" :error="err('expires_at')" data-test="expires" />
            <UiInput v-model="form.purpose" :label="t('tmp.purpose')" />
            <p class="m-0 text-sm" style="color: var(--muted)">{{ t('tmp.scopeNote') }}</p>
            <div><UiButton variant="primary" type="submit" data-test="invite">{{ t('tmp.invite') }}</UiButton></div>
        </form>
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('tmp.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <p v-else-if="rows.length === 0" data-test="empty">{{ t('tmp.empty') }}</p>
        <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
            <li v-for="r in rows" :key="r.id" class="flex flex-wrap items-center gap-3 rounded-lg border p-3" style="border-color: var(--line3)" data-test="row">
                <span class="font-semibold">{{ r.name }}</span><span class="text-sm">{{ r.email }}</span>
                <UiPill :tone="tone(r.state)">{{ t(`tmp.states.${r.state}`) }}</UiPill>
                <span class="text-sm">{{ t('tmp.until', { date: d(new Date(r.expires_at), 'short') }) }}</span>
                <UiButton v-if="manage && r.state === 'active'" variant="danger" data-test="revoke" @click="revoke(r)">{{ t('tmp.revoke') }}</UiButton>
            </li>
        </ul>
    </section>
</template>

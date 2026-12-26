<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';

interface Warranty {
    id: string; device_id: string; device_name: string | null; provider: string | null; starts_on: string; effective_ends_on: string; status: 'ok' | 'soon' | 'overdue' | 'na'; days_remaining: number | null;
    extensions?: { id: string; new_ends_on: string; reason: string | null }[]; claims?: { id: string; reported_on: string; description: string; status: string }[]; claim_notice?: string;
}

/** Garantien (DB-087): Übersicht, Verlängerung, Garantiefall dokumentieren. Der Garantiefall begründet keinen Anspruch automatisch. Ohne deviceId: alle sichtbaren Geräte. */
const props = defineProps<{ deviceId?: string }>();
const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const rows = ref<Warranty[]>([]);
const loading = ref(true);
const failed = ref(false);
const open = ref<Warranty | null>(null);
const mode = ref<'extend' | 'claim' | 'new' | null>(null);
const form = reactive({ new_ends_on: '', reason: '', reported_on: '', description: '', starts_on: '', ends_on: '', provider: '' });
const errors = ref<Record<string, string[]>>({});
const manage = computed(() => auth.can('warranties.manage'));
const tone = (s: string) => ({ ok: 'ok', soon: 'soon', overdue: 'over', na: 'na' })[s] as 'ok' | 'soon' | 'over' | 'na';
const err = (k: string) => errors.value[k]?.[0];

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const url = props.deviceId ? `/api/v1/devices/${props.deviceId}/warranties` : '/api/v1/warranties';
        rows.value = (await api<{ data: Warranty[] }>('GET', url)).data;
    } catch { failed.value = true; } finally { loading.value = false; }
}
async function show(w: Warranty) {
    open.value = (await api<{ data: Warranty }>('GET', `/api/v1/warranties/${w.id}`)).data;
}
function start(m: 'extend' | 'claim' | 'new') { mode.value = m; errors.value = {}; Object.assign(form, { new_ends_on: '', reason: '', reported_on: '', description: '', starts_on: '', ends_on: '', provider: '' }); }
async function submit() {
    errors.value = {};
    try {
        if (mode.value === 'extend') await api('POST', `/api/v1/warranties/${open.value!.id}/extensions`, { new_ends_on: form.new_ends_on, reason: form.reason || null });
        else if (mode.value === 'claim') await api('POST', `/api/v1/warranties/${open.value!.id}/claims`, { reported_on: form.reported_on, description: form.description });
        else await api('POST', `/api/v1/devices/${props.deviceId}/warranties`, { starts_on: form.starts_on, ends_on: form.ends_on, provider: form.provider || null });
        toast.push(t('common.saved'), 'ok');
        mode.value = null;
        await load();
        if (open.value) await show(open.value);
    } catch (e) {
        if (e instanceof ApiError) errors.value = e.errors;
        toast.push(t('warr.saveFailed'), 'error');
    }
}
onMounted(load);
</script>

<template>
    <div>
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('warr.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <template v-else>
            <UiButton v-if="deviceId && manage" class="mb-3" data-test="new" @click="start('new')">{{ t('warr.new') }}</UiButton>
            <p v-if="rows.length === 0" data-test="empty">{{ t('warr.empty') }}</p>
            <ul v-else class="m-0 flex list-none flex-col gap-2 p-0">
                <li v-for="w in rows" :key="w.id" class="rounded-lg border p-3" style="border-color: var(--line3)" data-test="row">
                    <button type="button" class="font-semibold underline" @click="show(w)">{{ w.device_name ?? t('warr.title') }}<span v-if="w.provider"> · {{ w.provider }}</span></button>
                    <div class="mt-1 flex flex-wrap items-center gap-2 text-sm"><UiPill :tone="tone(w.status)">{{ t(`warr.status.${w.status}`) }}</UiPill><span>{{ w.starts_on }} – {{ w.effective_ends_on }}</span><span v-if="w.days_remaining !== null">{{ t('warr.daysRemaining', { n: w.days_remaining }) }}</span></div>
                </li>
            </ul>
            <div v-if="open" class="mt-4 rounded-lg border p-4" style="border-color: var(--line3)" data-test="detail">
                <h3 class="mt-0 text-base">{{ t('warr.details') }}</h3>
                <p class="text-sm" style="color: var(--muted)" data-test="claim-notice">{{ open.claim_notice }}</p>
                <h4>{{ t('warr.extensions') }}</h4>
                <p v-if="!open.extensions?.length">{{ t('common.none') }}</p>
                <ul v-else class="m-0"><li v-for="e in open.extensions" :key="e.id">{{ e.new_ends_on }}<span v-if="e.reason"> – {{ e.reason }}</span></li></ul>
                <h4>{{ t('warr.claims') }}</h4>
                <p v-if="!open.claims?.length">{{ t('common.none') }}</p>
                <ul v-else class="m-0"><li v-for="c in open.claims" :key="c.id" data-test="claim">{{ c.reported_on }} · {{ c.description }} ({{ t(`warr.claimStatus.${c.status}`) }})</li></ul>
                <div v-if="manage" class="mt-3 flex gap-2"><UiButton data-test="extend" @click="start('extend')">{{ t('warr.extend') }}</UiButton><UiButton data-test="claim" @click="start('claim')">{{ t('warr.claim') }}</UiButton></div>
            </div>
            <form v-if="mode" class="mt-4 flex max-w-xl flex-col gap-3" data-test="form" @submit.prevent="submit">
                <template v-if="mode === 'extend'"><UiInput v-model="form.new_ends_on" type="date" :label="t('warr.newEnd')" :error="err('new_ends_on')" data-test="new-end" /><UiTextarea v-model="form.reason" :label="t('warr.reason')" :rows="2" /></template>
                <template v-else-if="mode === 'claim'"><UiInput v-model="form.reported_on" type="date" :label="t('warr.reportedOn')" :error="err('reported_on')" data-test="reported" /><UiTextarea v-model="form.description" :label="t('warr.description')" :error="err('description')" data-test="claim-desc" /></template>
                <template v-else><UiInput v-model="form.provider" :label="t('warr.provider')" /><UiInput v-model="form.starts_on" type="date" :label="t('warr.start')" :error="err('starts_on')" /><UiInput v-model="form.ends_on" type="date" :label="t('warr.end')" :error="err('ends_on')" /></template>
                <div class="flex gap-2"><UiButton variant="primary" type="submit" data-test="submit">{{ t('common.save') }}</UiButton><UiButton @click="mode = null">{{ t('common.cancel') }}</UiButton></div>
            </form>
        </template>
    </div>
</template>

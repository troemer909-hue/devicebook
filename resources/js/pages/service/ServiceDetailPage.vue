<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import TranslateButton from '../../components/app/TranslateButton.vue';
import ServiceWorkPanel from './ServiceWorkPanel.vue';
import UiButton from '../../components/ui/UiButton.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiPill from '../../components/ui/UiPill.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';

interface Message { id: string; visibility: string; body: string; author_name: string; created_at: string }
interface Detail {
    id: string; reference: string; title: string; description: string | null; status: string; priority: string; device_id: string; device_name: string | null; organization_id: string; assignee_id: string | null;
    allowed_transitions: string[]; status_changes: { from: string | null; to: string; reason: string | null; user_name: string | null; occurred_at: string }[]; messages: Message[];
    appointments: { id: string; starts_at: string; ends_at: string | null; status: string }[]; linked_tasks: { id: string; kind: string; title: string; completed_on: string | null }[];
    attachments: { id: string; name: string | null }[]; attachment_notice: string; work_orders: { id: string; performed_on: string; work_done: string; duration_minutes: number | null }[];
}

/** Detail einer Serviceanfrage (DB-082/083): Verlauf, Nachrichten, nur erlaubte Statusübergänge, Verknüpfungen zu Wartungen/Prüfungen. */
const { t, d } = useI18n();
const route = useRoute();
const auth = useAuthStore();
const toast = useToastStore();
const item = ref<Detail | null>(null);
const failed = ref(false);
const reply = ref('');
const visibility = ref('customer');
const next = ref('');
const reason = ref('');
const canReply = computed(() => auth.can('service.reply'));
const internal = computed(() => auth.can('content.view_internal'));

async function load() {
    failed.value = false;
    try { item.value = (await api<{ data: Detail }>('GET', `/api/v1/service-requests/${route.params.id}`)).data; } catch { failed.value = true; }
}
async function act(path: string, body: unknown, ok: string) {
    try { await api('POST', `/api/v1/service-requests/${route.params.id}/${path}`, body); toast.push(ok, 'ok'); await load(); return true; } catch (e) {
        toast.push(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t('auth.genericError'), 'error');
        return false;
    }
}
async function send() { if (await act('reply', { body: reply.value, visibility: internal.value ? visibility.value : 'customer' }, t('svc.replied'))) reply.value = ''; }
async function move() { if (await act('transition', { status: next.value, reason: reason.value || null }, t('svc.moved'))) { next.value = ''; reason.value = ''; } }
onMounted(load);
</script>

<template>
    <section>
        <p v-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('svc.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></p>
        <template v-else-if="item">
            <UiPageHeader :title="`${item.reference} · ${item.title}`" :subtitle="item.device_name ?? ''" />
            <div class="mb-4 flex flex-wrap items-center gap-2"><UiPill tone="svc" data-test="status">{{ t(`svc.statuses.${item.status}`) }}</UiPill><span>{{ t(`svc.priorities.${item.priority}`) }}</span><RouterLink v-if="auth.can('devices.view')" :to="`/geraete/${item.device_id}`">{{ t('svc.openDevice') }}</RouterLink></div>
            <p v-if="item.description" class="whitespace-pre-wrap">{{ item.description }}</p>

            <ServiceWorkPanel v-if="auth.can('service.manage') || auth.can('service.work')" :request-id="item.id" :organization-id="item.organization_id" :assignee-id="item.assignee_id" @changed="load" />
            <div v-if="canReply && item.allowed_transitions.length" class="my-4 flex max-w-xl flex-col gap-2 rounded-lg border p-3" style="border-color: var(--line3)" data-test="transition">
                <UiSelect v-model="next" :label="t('svc.moveTo')" :options="[{ value: '', label: t('common.none') }, ...item.allowed_transitions.map((s) => ({ value: s, label: t(`svc.statuses.${s}`) }))]" data-test="next" />
                <UiTextarea v-model="reason" :label="t('svc.reason')" :rows="2" />
                <div><UiButton variant="primary" :disabled="!next" data-test="move" @click="move">{{ t('svc.move') }}</UiButton></div>
            </div>

            <h2 class="text-base">{{ t('svc.messages') }}</h2>
            <ul class="m-0 flex list-none flex-col gap-2 p-0">
                <li v-for="m in item.messages" :key="m.id" class="rounded-lg border p-3" style="border-color: var(--line3)" data-test="message">
                    <div class="text-sm" style="color: var(--muted)">{{ m.author_name }} · {{ d(new Date(m.created_at), 'short') }}<UiPill v-if="m.visibility === 'internal'" tone="lock" class="ml-2">{{ t('svc.internal') }}</UiPill></div>
                    <TranslateButton source-type="service_message" :source-id="m.id" field="body" :original="m.body" />
                </li>
            </ul>
            <form v-if="canReply" class="mt-3 flex max-w-xl flex-col gap-2" @submit.prevent="send">
                <UiTextarea v-model="reply" :label="t('svc.reply')" data-test="reply" />
                <UiSelect v-if="internal" v-model="visibility" :label="t('svc.visibility')" :options="[{ value: 'customer', label: t('svc.forCustomer') }, { value: 'internal', label: t('svc.internal') }]" />
                <div><UiButton variant="primary" type="submit" :disabled="!reply.trim()" data-test="send">{{ t('svc.send') }}</UiButton></div>
            </form>

            <template v-if="item.work_orders.length">
                <h2 class="text-base">{{ t('svc.workOrders') }}</h2>
                <ul class="m-0 list-none p-0" data-test="work-orders"><li v-for="w in item.work_orders" :key="w.id">{{ w.performed_on }} · {{ w.work_done }}<span v-if="w.duration_minutes !== null"> · {{ t('svc.minutes', { n: w.duration_minutes }) }}</span></li></ul>
            </template>
            <h2 class="text-base">{{ t('svc.history') }}</h2>
            <ol class="m-0 list-none p-0" data-test="history">
                <li v-for="(c, i) in item.status_changes" :key="i" class="text-sm">{{ d(new Date(c.occurred_at), 'short') }} · {{ t(`svc.statuses.${c.to}`) }}<span v-if="c.user_name"> · {{ c.user_name }}</span><span v-if="c.reason"> – {{ c.reason }}</span></li>
            </ol>
            <template v-if="item.linked_tasks.length">
                <h2 class="text-base">{{ t('svc.linkedTasks') }}</h2>
                <ul class="m-0 list-none p-0" data-test="linked"><li v-for="l in item.linked_tasks" :key="l.id"><RouterLink :to="`/aufgaben/${l.id}`">{{ l.title }}</RouterLink><span v-if="l.completed_on"> · {{ l.completed_on }}</span></li></ul>
            </template>
            <template v-if="item.appointments.length">
                <h2 class="text-base">{{ t('svc.appointments') }}</h2>
                <ul class="m-0 list-none p-0"><li v-for="a in item.appointments" :key="a.id">{{ d(new Date(a.starts_at), 'short') }}</li></ul>
            </template>
            <p v-if="item.attachments.length" class="text-sm" style="color: var(--muted)">{{ t('svc.attachments', { n: item.attachments.length }) }} · {{ item.attachment_notice }}</p>
        </template>
        <p v-else role="status">{{ t('common.loading') }}</p>
    </section>
</template>

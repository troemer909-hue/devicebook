<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';

/** Arbeitsbereich einer Serviceanfrage (DB-083): zuweisen, Termin, Wartung/Prüfung verknüpfen, Arbeit dokumentieren. Jede Aktion nur mit passendem Recht. */
const props = defineProps<{ requestId: string; organizationId: string; assigneeId: string | null }>();
const emit = defineEmits<{ changed: [] }>();
const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const people = ref<{ id: string; name: string }[]>([]);
const tasks = ref<{ id: string; title: string; device_name: string | null }[]>([]);
const errors = ref<Record<string, string[]>>({});
const assignee = ref(props.assigneeId ?? '');
const appt = reactive({ starts_at: '', ends_at: '', technician_id: '', note: '' });
const task = ref('');
const work = reactive({ performed_on: '', work_done: '', duration_minutes: '' });
const err = (k: string) => errors.value[k]?.[0];

async function post(path: string, body: unknown, done: string): Promise<boolean> {
    errors.value = {};
    try { await api('POST', `/api/v1/service-requests/${props.requestId}/${path}`, body); toast.push(done, 'ok'); emit('changed'); return true; } catch (e) {
        if (e instanceof ApiError) errors.value = e.errors;
        toast.push(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t('auth.genericError'), 'error');
        return false;
    }
}
const assign = () => post('assign', { assignee_id: assignee.value || null }, t('svc.assigned'));
async function addAppointment() {
    if (await post('appointments', { starts_at: appt.starts_at, ends_at: appt.ends_at, technician_id: appt.technician_id || null, note: appt.note || null }, t('svc.appointmentAdded'))) Object.assign(appt, { starts_at: '', ends_at: '', technician_id: '', note: '' });
}
async function link() { if (await post('linked-tasks', { task_id: task.value }, t('svc.linked'))) task.value = ''; }
async function document() {
    if (await post('work-orders', { performed_on: work.performed_on, work_done: work.work_done, duration_minutes: work.duration_minutes === '' ? null : Number(work.duration_minutes) }, t('svc.workDocumented'))) Object.assign(work, { performed_on: '', work_done: '', duration_minutes: '' });
}
onMounted(async () => {
    try {
        if (auth.can('service.manage') || auth.can('service.work')) people.value = (await api<{ data: { id: string; name: string }[] }>('GET', `/api/v1/organizations/${props.organizationId}/responsibles`)).data;
    } catch { people.value = []; }
    try { if (auth.can('service.work')) tasks.value = (await api<{ data: typeof tasks.value }>('GET', '/api/v1/calendar')).data; } catch { tasks.value = []; }
});
</script>

<template>
    <div class="my-4 flex flex-col gap-4" data-test="work-panel">
        <form v-if="auth.can('service.manage')" class="flex max-w-xl flex-col gap-2 rounded-lg border p-3" style="border-color: var(--line3)" data-test="assign-form" @submit.prevent="assign">
            <UiSelect v-model="assignee" :label="t('svc.assignee')" :options="[{ value: '', label: t('svc.unassigned') }, ...people.map((p) => ({ value: p.id, label: p.name }))]" data-test="assignee" />
            <div><UiButton variant="primary" type="submit" data-test="assign">{{ t('svc.assign') }}</UiButton></div>
        </form>
        <template v-if="auth.can('service.work')">
            <form class="flex max-w-xl flex-col gap-2 rounded-lg border p-3" style="border-color: var(--line3)" data-test="appt-form" @submit.prevent="addAppointment">
                <h3 class="m-0 text-base">{{ t('svc.addAppointment') }}</h3>
                <UiInput v-model="appt.starts_at" type="datetime-local" :label="t('svc.starts')" :error="err('starts_at')" data-test="starts" />
                <UiInput v-model="appt.ends_at" type="datetime-local" :label="t('svc.ends')" :error="err('ends_at')" data-test="ends" />
                <UiSelect v-model="appt.technician_id" :label="t('svc.technician')" :options="[{ value: '', label: t('common.none') }, ...people.map((p) => ({ value: p.id, label: p.name }))]" />
                <UiInput v-model="appt.note" :label="t('svc.note')" />
                <div><UiButton variant="primary" type="submit" data-test="add-appt">{{ t('svc.addAppointment') }}</UiButton></div>
            </form>
            <form class="flex max-w-xl flex-col gap-2 rounded-lg border p-3" style="border-color: var(--line3)" data-test="link-form" @submit.prevent="link">
                <h3 class="m-0 text-base">{{ t('svc.linkTask') }}</h3>
                <UiSelect v-model="task" :label="t('svc.task')" :error="err('task_id')" :options="[{ value: '', label: t('common.none') }, ...tasks.map((x) => ({ value: x.id, label: `${x.title}${x.device_name ? ` · ${x.device_name}` : ''}` }))]" data-test="task" />
                <div><UiButton variant="primary" type="submit" :disabled="!task" data-test="link">{{ t('svc.linkTask') }}</UiButton></div>
            </form>
            <form class="flex max-w-xl flex-col gap-2 rounded-lg border p-3" style="border-color: var(--line3)" data-test="work-form" @submit.prevent="document">
                <h3 class="m-0 text-base">{{ t('svc.documentWork') }}</h3>
                <UiInput v-model="work.performed_on" type="date" :label="t('svc.performedOn')" :error="err('performed_on')" data-test="performed" />
                <UiTextarea v-model="work.work_done" :label="t('svc.workDone')" :error="err('work_done')" data-test="work-done" />
                <UiInput v-model="work.duration_minutes" type="number" :label="t('svc.duration')" :error="err('duration_minutes')" />
                <div><UiButton variant="primary" type="submit" data-test="save-work">{{ t('common.save') }}</UiButton></div>
            </form>
        </template>
    </div>
</template>

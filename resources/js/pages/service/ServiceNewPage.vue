<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { api, ApiError, apiUpload } from '../../api/client';
import { clearDraft, loadDraft, saveDraft } from '../../composables/draft';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';

/** Störung melden (DB-082): ein Formular, Gerät vorbelegt (QR/Geräteakte), Fotos, Hinweis zu Patientendaten; der Entwurf bleibt lokal erhalten (DB-092). */
const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const toast = useToastStore();
const DRAFT = 'service-new';
const form = reactive({ device_id: String(route.query.device ?? ''), title: '', description: '', priority: 'normal' });
const devices = ref<{ id: string; name: string }[]>([]);
const files = ref<File[]>([]);
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);
const err = (k: string) => errors.value[k]?.[0];

onMounted(async () => {
    const d = loadDraft<typeof form>(DRAFT);
    if (d) Object.assign(form, { ...d, device_id: form.device_id || d.device_id });
    try { devices.value = (await api<{ data: { id: string; name: string }[] }>('GET', '/api/v1/devices?per_page=100')).data; } catch { toast.push(t('svc.loadFailed'), 'error'); }
});
watch(form, () => saveDraft(DRAFT, { ...form }), { deep: true });
function pick(e: Event) { files.value = [...((e.target as HTMLInputElement).files ?? [])]; }

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        const r = await api<{ data: { id: string } }>('POST', '/api/v1/service-requests', { ...form });
        const failed: string[] = [];
        for (const f of files.value) {
            const fd = new FormData();
            fd.append('file', f);
            fd.append('visibility', 'customer');
            try { await apiUpload(`/api/v1/service-requests/${r.data.id}/attachments`, fd); } catch { failed.push(f.name); }
        }
        clearDraft(DRAFT);
        toast.push(failed.length ? t('svc.createdPartial', { names: failed.join(', ') }) : t('svc.created'), failed.length ? 'error' : 'ok');
        await router.push(`/service/${r.data.id}`);
    } catch (e) {
        if (e instanceof ApiError) errors.value = e.errors;
        toast.push(t('svc.createFailed'), 'error');
    } finally { busy.value = false; }
}
</script>

<template>
    <section>
        <UiPageHeader :title="t('svc.newTitle')" :subtitle="t('svc.newSubtitle')" />
        <form novalidate class="flex max-w-xl flex-col gap-4" @submit.prevent="submit">
            <UiSelect v-model="form.device_id" :label="t('svc.device')" :error="err('device_id')" :options="[{ value: '', label: t('common.none') }, ...devices.map((d) => ({ value: d.id, label: d.name }))]" data-test="device" />
            <UiInput v-model="form.title" :label="t('svc.fieldTitle')" :error="err('title')" data-test="title" />
            <UiTextarea v-model="form.description" :label="t('svc.fieldDescription')" :error="err('description')" data-test="description" />
            <UiSelect v-model="form.priority" :label="t('svc.priority')" :options="['low', 'normal', 'high', 'urgent'].map((p) => ({ value: p, label: t(`svc.priorities.${p}`) }))" data-test="priority" />
            <div class="ui-field">
                <label for="photos" class="ui-label">{{ t('svc.photos') }}</label>
                <input id="photos" type="file" accept="image/*" capture="environment" multiple data-test="photos" @change="pick" />
            </div>
            <p class="m-0 text-sm" style="color: var(--muted)" role="note" data-test="patient-notice">{{ t('svc.patientNotice') }}</p>
            <div><UiButton variant="primary" type="submit" :disabled="busy" data-test="submit">{{ t('svc.submit') }}</UiButton></div>
        </form>
    </section>
</template>

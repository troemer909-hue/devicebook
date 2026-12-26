<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import UiButton from '../../components/ui/UiButton.vue';
import UiCheckbox from '../../components/ui/UiCheckbox.vue';
import UiDialog from '../../components/ui/UiDialog.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiSelect from '../../components/ui/UiSelect.vue';
import UiTextarea from '../../components/ui/UiTextarea.vue';

interface Category { key: string; default: boolean; mandatory: boolean; count: number }
interface Blocker { key: string; count: number }
interface Named { id: string; name: string; organization_id?: string }

const props = defineProps<{ open: boolean; deviceId: string; deviceName: string; organizationId: string }>();
const emit = defineEmits<{ close: []; done: [] }>();
const { t, te } = useI18n();

type Step = 'target' | 'scope' | 'confirm' | 'done';
const step = ref<Step>('target');
const loading = ref(false);
const failed = ref(false);
const busy = ref(false);
const errors = ref<Record<string, string[]>>({});
const err = (f: string) => errors.value[f]?.[0];
const organizations = ref<Named[]>([]);
const allSites = ref<Named[]>([]);
const rooms = ref<Named[]>([]);
const departments = ref<Named[]>([]);
const categories = ref<Category[]>([]);
const blockers = ref<Blocker[]>([]);
const chosen = reactive<Record<string, boolean>>({});
const form = reactive({ target_organization_id: '', handover_date: new Date().toISOString().slice(0, 10), reason: 'sale', site_id: '', room_id: '', department_id: '', note: '', open_items: 'block' });
const confirmed = ref(false);
const REASONS = ['sale', 'move', 'other'];

const targets = computed(() => organizations.value.filter((o) => o.id !== props.organizationId));
const sites = computed(() => allSites.value.filter((s) => s.organization_id === form.target_organization_id));
const hasBlockers = computed(() => blockers.value.length > 0);
const notCarried = computed(() => categories.value.filter((c) => !chosen[c.key]));
const canTarget = computed(() => !!form.target_organization_id && !!form.site_id && !!form.handover_date);
const canConfirm = computed(() => confirmed.value && !busy.value && (!hasBlockers.value || form.open_items === 'transfer'));

async function load() {
    loading.value = true;
    failed.value = false;
    step.value = 'target';
    errors.value = {};
    confirmed.value = false;
    Object.assign(form, { target_organization_id: '', site_id: '', room_id: '', department_id: '', note: '', open_items: 'block', reason: 'sale' });
    try {
        const [orgs, st, pre] = await Promise.all([
            api<{ data: Named[] }>('GET', '/api/v1/organizations'),
            api<{ data: Named[] }>('GET', '/api/v1/sites'),
            api<{ data: { categories: Category[]; blockers: Blocker[] } }>('GET', `/api/v1/devices/${props.deviceId}/handover`),
        ]);
        organizations.value = orgs.data;
        allSites.value = st.data;
        categories.value = pre.data.categories;
        blockers.value = pre.data.blockers;
        for (const c of pre.data.categories) chosen[c.key] = c.mandatory || c.default;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}
watch(() => props.open, (o) => { if (o) void load(); });

watch(() => form.target_organization_id, () => { form.site_id = ''; });
watch(() => form.site_id, async (id) => {
    form.room_id = '';
    form.department_id = '';
    rooms.value = [];
    departments.value = [];
    if (!id) return;
    try {
        const [r, d] = await Promise.all([api<{ data: Named[] }>('GET', `/api/v1/sites/${id}/rooms`), api<{ data: Named[] }>('GET', `/api/v1/sites/${id}/departments`)]);
        rooms.value = r.data;
        departments.value = d.data;
    } catch { /* Raum und Abteilung sind optional */ }
});

async function submit() {
    busy.value = true;
    errors.value = {};
    try {
        await api('POST', `/api/v1/devices/${props.deviceId}/handover`, {
            target_organization_id: form.target_organization_id, handover_date: form.handover_date, reason: form.reason, site_id: form.site_id,
            room_id: form.room_id || null, department_id: form.department_id || null, categories: { ...chosen }, open_items: form.open_items, note: form.note.trim() || null,
        });
        step.value = 'done';
    } catch (e) {
        if (e instanceof ApiError && e.status === 422) {
            errors.value = e.errors;
            step.value = errors.value.target_organization_id || errors.value.site_id || errors.value.room_id || errors.value.department_id || errors.value.handover_date || errors.value.reason ? 'target' : 'scope';
        } else {
            failed.value = true;
        }
    } finally {
        busy.value = false;
    }
}
const targetName = computed(() => organizations.value.find((o) => o.id === form.target_organization_id)?.name ?? '');
const siteName = computed(() => sites.value.find((s) => s.id === form.site_id)?.name ?? '');
const stepIndex = computed(() => ['target', 'scope', 'confirm'].indexOf(step.value) + 1);
</script>

<template>
    <UiDialog :open="open" :title="t('handover.title', { name: deviceName })" @close="emit('close')">
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <p v-else-if="failed" role="alert" data-test="ho-failed">{{ t('handover.failed') }}</p>

        <div v-else-if="step === 'done'" role="status" class="flex flex-col gap-2" data-test="ho-done">
            <strong>{{ t('handover.doneTitle') }}</strong>
            <span>{{ t('handover.doneText', { target: targetName }) }}</span>
            <span>{{ t('handover.doneQr') }}</span>
        </div>

        <div v-else class="flex flex-col gap-4">
            <p class="m-0 text-sm text-[var(--muted)]" data-test="ho-step">{{ t('handover.step', { n: stepIndex, total: 3 }) }}: {{ t(`handover.steps.${step}`) }}</p>

            <template v-if="step === 'target'">
                <UiSelect v-model="form.target_organization_id" :label="t('handover.target')" :options="[{ value: '', label: t('handover.choose') }, ...targets.map((o) => ({ value: o.id, label: o.name }))]" data-test="ho-target" />
                <p v-if="err('target_organization_id')" role="alert" class="m-0 text-[var(--danger)]">{{ err('target_organization_id') }}</p>
                <UiInput v-model="form.handover_date" type="date" :label="t('handover.date')" :error="err('handover_date')" data-test="ho-date" />
                <UiSelect v-model="form.reason" :label="t('handover.reason')" :options="REASONS.map((r) => ({ value: r, label: t(`handover.reasons.${r}`) }))" data-test="ho-reason" />
                <UiSelect v-model="form.site_id" :label="t('handover.site')" :disabled="!form.target_organization_id" :options="[{ value: '', label: t('handover.choose') }, ...sites.map((s) => ({ value: s.id, label: s.name }))]" data-test="ho-site" />
                <p v-if="err('site_id')" role="alert" class="m-0 text-[var(--danger)]">{{ err('site_id') }}</p>
                <UiSelect v-model="form.room_id" :label="t('handover.room')" :disabled="!form.site_id" :options="[{ value: '', label: t('common.none') }, ...rooms.map((s) => ({ value: s.id, label: s.name }))]" />
                <UiSelect v-model="form.department_id" :label="t('handover.department')" :disabled="!form.site_id" :options="[{ value: '', label: t('common.none') }, ...departments.map((s) => ({ value: s.id, label: s.name }))]" />
                <p class="m-0 text-sm text-[var(--muted)]">{{ t('handover.siteRequired') }}</p>
            </template>

            <template v-else-if="step === 'scope'">
                <p class="m-0">{{ t('handover.scopeIntro') }}</p>
                <ul class="m-0 flex list-none flex-col gap-2 p-0" data-test="ho-categories">
                    <li v-for="c in categories" :key="c.key">
                        <UiCheckbox :model-value="chosen[c.key]" :label="`${t(`handover.categories.${c.key}`)} (${c.count})`" :disabled="c.mandatory" :data-test="`ho-cat-${c.key}`" @update:model-value="(v: boolean) => (chosen[c.key] = v)" />
                    </li>
                </ul>
                <div v-if="hasBlockers" role="alert" class="rounded border border-[var(--border)] p-3" data-test="ho-blockers">
                    <strong>{{ t('handover.openItems') }}</strong>
                    <ul class="my-2"><li v-for="b in blockers" :key="b.key">{{ b.count }} × {{ te(`handover.blockers.${b.key}`) ? t(`handover.blockers.${b.key}`) : b.key }}</li></ul>
                    <UiSelect v-model="form.open_items" :label="t('handover.openItemsAction')" :options="[{ value: 'block', label: t('handover.openBlock') }, { value: 'transfer', label: t('handover.openTransfer') }]" data-test="ho-open" />
                </div>
                <p v-if="err('open_items') || err('categories')" role="alert" class="m-0 text-[var(--danger)]">{{ err('open_items') ?? err('categories') }}</p>
                <UiTextarea v-model="form.note" :label="t('handover.note')" :rows="2" />
            </template>

            <template v-else>
                <dl class="m-0 grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1" data-test="ho-summary">
                    <dt>{{ t('handover.target') }}</dt><dd class="m-0">{{ targetName }}</dd>
                    <dt>{{ t('handover.date') }}</dt><dd class="m-0">{{ form.handover_date }} · {{ t(`handover.reasons.${form.reason}`) }}</dd>
                    <dt>{{ t('handover.site') }}</dt><dd class="m-0">{{ siteName }}</dd>
                    <dt>{{ t('handover.carried') }}</dt><dd class="m-0">{{ categories.filter((c) => chosen[c.key]).map((c) => t(`handover.categories.${c.key}`)).join('; ') }}</dd>
                </dl>
                <div role="alert" class="rounded border border-[var(--border)] p-3" data-test="ho-warning">
                    <strong>{{ t('handover.warningTitle') }}</strong>
                    <ul class="my-2">
                        <li v-for="c in notCarried" :key="c.key" :data-test="`ho-not-${c.key}`">{{ t(`handover.categories.${c.key}`) }}</li>
                        <li>{{ t('handover.warnAccess') }}</li>
                        <li>{{ t('handover.warnQr') }}</li>
                        <li>{{ t('handover.warnIrreversible') }}</li>
                    </ul>
                </div>
                <UiCheckbox v-model="confirmed" :label="t('handover.confirm')" data-test="ho-confirm" />
            </template>
        </div>

        <template #footer>
            <template v-if="step === 'done'"><UiButton variant="primary" data-test="ho-close" @click="emit('done')">{{ t('common.close') }}</UiButton></template>
            <template v-else-if="!loading && !failed">
                <UiButton @click="step === 'target' ? emit('close') : (step = step === 'confirm' ? 'scope' : 'target')">{{ step === 'target' ? t('common.cancel') : t('common.back') }}</UiButton>
                <UiButton v-if="step === 'target'" variant="primary" :disabled="!canTarget" data-test="ho-next" @click="step = 'scope'">{{ t('common.next') }}</UiButton>
                <UiButton v-else-if="step === 'scope'" variant="primary" data-test="ho-next" @click="step = 'confirm'">{{ t('common.next') }}</UiButton>
                <UiButton v-else variant="primary" :disabled="!canConfirm" data-test="ho-submit" @click="submit">{{ t('handover.submit') }}</UiButton>
            </template>
            <UiButton v-else @click="emit('close')">{{ t('common.close') }}</UiButton>
        </template>
    </UiDialog>
</template>

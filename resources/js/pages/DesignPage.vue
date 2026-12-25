<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import UiButton from '../components/ui/UiButton.vue';
import UiCard from '../components/ui/UiCard.vue';
import UiCheckbox from '../components/ui/UiCheckbox.vue';
import UiDialog from '../components/ui/UiDialog.vue';
import UiEmptyState from '../components/ui/UiEmptyState.vue';
import UiInput from '../components/ui/UiInput.vue';
import UiMenu from '../components/ui/UiMenu.vue';
import UiPageHeader from '../components/ui/UiPageHeader.vue';
import UiPill from '../components/ui/UiPill.vue';
import UiSelect from '../components/ui/UiSelect.vue';
import UiSwitch from '../components/ui/UiSwitch.vue';
import UiTable from '../components/ui/UiTable.vue';
import UiTabs from '../components/ui/UiTabs.vue';
import UiTextarea from '../components/ui/UiTextarea.vue';
import { useToastStore } from '../stores/toast';

const { t } = useI18n();
const toast = useToastStore();
const name = ref('');
const site = ref('a');
const notes = ref('');
const agree = ref(false);
const notify = ref(true);
const dialog = ref(false);
const tab = ref('a');
const sortKey = ref('name');
const sortDir = ref<'asc' | 'desc'>('asc');
const rows = ref([
    { id: '1', name: 'Dental Unit A3', site: 'Hauptstandort', tone: 'ok' },
    { id: '2', name: 'Autoklav B1', site: 'Außenstelle', tone: 'soon' },
    { id: '3', name: 'Kompressor K7', site: 'Hauptstandort', tone: 'over' },
]);
function sort(key: string) {
    sortDir.value = sortKey.value === key && sortDir.value === 'asc' ? 'desc' : 'asc';
    sortKey.value = key;
    const dir = sortDir.value === 'asc' ? 1 : -1;
    rows.value = [...rows.value].sort((x, y) => String((x as Record<string, unknown>)[key]).localeCompare(String((y as Record<string, unknown>)[key])) * dir);
}
const label = (tone: string) => t({ ok: 'design.statusOk', soon: 'design.statusSoon', over: 'design.statusOver' }[tone] as string);
</script>

<template>
    <div class="flex flex-col gap-6">
        <UiPageHeader :title="t('design.title')" :subtitle="t('design.subtitle')" />
        <UiCard :title="t('design.buttons')">
            <div class="flex flex-wrap gap-2">
                <UiButton variant="primary">{{ t('design.primary') }}</UiButton>
                <UiButton>{{ t('design.secondary') }}</UiButton>
                <UiButton variant="ghost">{{ t('design.ghost') }}</UiButton>
                <UiButton variant="danger">{{ t('design.danger') }}</UiButton>
                <UiButton variant="primary" loading>{{ t('design.busy') }}</UiButton>
                <UiButton disabled>{{ t('common.cancel') }}</UiButton>
            </div>
        </UiCard>
        <UiCard :title="t('design.forms')">
            <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr))">
                <UiInput v-model="name" :label="t('design.name')" :hint="t('design.nameHint')" :error="name === '' ? t('design.nameError') : undefined" required />
                <UiSelect v-model="site" :label="t('design.site')" :options="[{ value: 'a', label: t('design.siteA') }, { value: 'b', label: t('design.siteB') }]" />
                <UiTextarea v-model="notes" :label="t('design.notes')" />
                <div class="flex flex-col gap-1">
                    <UiCheckbox v-model="agree" :label="t('design.agree')" />
                    <UiSwitch v-model="notify" :label="t('design.notify')" />
                </div>
            </div>
        </UiCard>
        <UiCard :title="t('design.table')">
            <UiTabs v-model="tab" :label="t('design.table')" :tabs="[{ id: 'a', label: t('design.tabA') }, { id: 'b', label: t('design.tabB') }, { id: 'c', label: t('design.tabC') }]" />
            <div class="mt-4">
                <UiTable
                    :columns="[{ key: 'name', label: t('design.colName'), sortable: true }, { key: 'site', label: t('design.colSite'), sortable: true }, { key: 'tone', label: t('design.colStatus') }]"
                    :rows="rows"
                    row-key="id"
                    :sort-key="sortKey"
                    :sort-dir="sortDir"
                    :caption="t('design.table')"
                    @sort="sort"
                >
                    <template #cell-tone="{ row }"><UiPill :tone="row.tone as 'ok' | 'soon' | 'over'">{{ label(row.tone as string) }}</UiPill></template>
                </UiTable>
            </div>
        </UiCard>
        <UiCard :title="t('design.feedback')">
            <div class="flex flex-wrap items-center gap-2">
                <UiPill tone="ok">{{ t('design.statusOk') }}</UiPill>
                <UiPill tone="soon">{{ t('design.statusSoon') }}</UiPill>
                <UiPill tone="over">{{ t('design.statusOver') }}</UiPill>
                <UiPill tone="lock">{{ t('design.statusLock') }}</UiPill>
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <UiButton @click="dialog = true">{{ t('design.openDialog') }}</UiButton>
                <UiMenu :label="t('design.menu')" :items="[{ id: 'edit', label: t('design.menuEdit') }, { id: 'copy', label: t('design.menuCopy') }]" />
                <UiButton @click="toast.push(t('design.toastText'), 'ok')">{{ t('design.showToast') }}</UiButton>
            </div>
            <div class="mt-4"><UiEmptyState :title="t('design.emptyTitle')" :text="t('design.emptyText')" /></div>
        </UiCard>
        <UiDialog :open="dialog" :title="t('design.dialogTitle')" @close="dialog = false">
            <p>{{ t('design.dialogText') }}</p>
            <template #footer>
                <UiButton @click="dialog = false">{{ t('common.cancel') }}</UiButton>
                <UiButton variant="primary" @click="dialog = false">{{ t('design.confirm') }}</UiButton>
            </template>
        </UiDialog>
    </div>
</template>

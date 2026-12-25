<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import UiCheckbox from '../ui/UiCheckbox.vue';
import UiInput from '../ui/UiInput.vue';
import UiSelect from '../ui/UiSelect.vue';

export interface FieldDef {
    id: string; field_group_id: string | null; key: string; type: string; label: string; description: string | null; unit: string | null;
    required: boolean; searchable: boolean; filterable: boolean; visibility: string; sort_order: number;
    options: { value: string; label: string }[] | null; rules: Record<string, number | string> | null;
}
export interface GroupDef { id: string; name: string; sort_order: number }
export type FieldValues = Record<string, unknown>;

const props = defineProps<{ fields: FieldDef[]; groups: GroupDef[]; modelValue: FieldValues; errors?: Record<string, string[]> }>();
const emit = defineEmits<{ 'update:modelValue': [value: FieldValues] }>();
const { t } = useI18n();

/** Gruppen in Reihenfolge, danach Felder ohne Gruppe; leere Gruppen entfallen. */
const sections = computed(() => {
    const sorted = (list: FieldDef[]) => [...list].sort((a, b) => a.sort_order - b.sort_order);
    const out = [...props.groups].sort((a, b) => a.sort_order - b.sort_order)
        .map((g) => ({ id: g.id, name: g.name, fields: sorted(props.fields.filter((f) => f.field_group_id === g.id)) }))
        .filter((s) => s.fields.length > 0);
    const rest = sorted(props.fields.filter((f) => !f.field_group_id || !props.groups.some((g) => g.id === f.field_group_id)));
    if (rest.length) out.push({ id: '_none', name: out.length ? t('deviceTypes.ungrouped') : '', fields: rest });
    return out;
});

function set(key: string, value: unknown) {
    emit('update:modelValue', { ...props.modelValue, [key]: value });
}
const str = (f: FieldDef) => (props.modelValue[f.key] == null ? '' : String(props.modelValue[f.key]));
const label = (f: FieldDef) => (f.unit ? `${f.label} (${f.unit})` : f.label);
const err = (f: FieldDef) => props.errors?.[`values.${f.key}`]?.[0];
const multi = (f: FieldDef) => (props.modelValue[f.key] as string[] | undefined) ?? [];
function toggle(f: FieldDef, value: string, on: boolean) {
    const cur = multi(f);
    set(f.key, on ? [...cur, value] : cur.filter((v) => v !== value));
}
</script>

<template>
    <div class="flex flex-col gap-6" data-test="dynamic-form">
        <fieldset v-for="s in sections" :key="s.id" class="m-0 flex flex-col gap-4 rounded border border-[var(--border)] p-4" :data-test="`section-${s.id}`">
            <legend v-if="s.name" class="px-1 font-semibold">{{ s.name }}</legend>
            <template v-for="f in s.fields" :key="f.id">
                <UiCheckbox v-if="f.type === 'boolean'" :model-value="modelValue[f.key] === true" :label="label(f) + (f.required ? ' *' : '')" :data-test="`field-${f.key}`" @update:model-value="set(f.key, $event)" />
                <div v-else-if="f.type === 'multiselect'" class="flex flex-col gap-1" role="group" :aria-label="label(f)" :data-test="`field-${f.key}`">
                    <span class="ui-label">{{ label(f) }}<span v-if="f.required"> *</span></span>
                    <UiCheckbox v-for="o in f.options ?? []" :key="o.value" :model-value="multi(f).includes(o.value)" :label="o.label" @update:model-value="toggle(f, o.value, $event)" />
                    <span v-if="err(f)" class="text-sm text-[var(--danger)]" role="alert">{{ err(f) }}</span>
                </div>
                <UiSelect v-else-if="f.type === 'select'" :model-value="str(f)" :label="label(f) + (f.required ? ' *' : '')" :options="[{ value: '', label: t('common.none') }, ...(f.options ?? [])]" :data-test="`field-${f.key}`" @update:model-value="set(f.key, $event)" />
                <UiInput v-else :model-value="str(f)" :type="f.type === 'date' ? 'date' : f.type === 'integer' || f.type === 'decimal' ? 'number' : 'text'" :label="label(f) + (f.required ? ' *' : '')" :hint="f.description ?? (f.type === 'file' || f.type === 'image' || f.type === 'link' ? t('deviceTypes.referenceHint') : undefined)" :error="err(f)" :data-test="`field-${f.key}`" @update:model-value="set(f.key, $event)" />
            </template>
        </fieldset>
        <p v-if="sections.length === 0" class="m-0 text-[var(--muted)]">{{ t('deviceTypes.noFields') }}</p>
    </div>
</template>

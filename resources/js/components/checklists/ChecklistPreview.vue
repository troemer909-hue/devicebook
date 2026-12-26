<script setup lang="ts">
import { useI18n } from 'vue-i18n';

export interface ChecklistItem {
    key: string; type: 'yes_no' | 'text' | 'measurement' | 'photo'; label: string; help_text: string | null; required: boolean; unit: string | null;
    target_nominal: number | null; target_min: number | null; target_max: number | null; source_kind: string | null; source_text: string | null;
}
defineProps<{ items: ChecklistItem[] }>();
const { t } = useI18n();

/** Sollwert als Text: Nennwert und/oder Bereich mit Einheit. */
function target(i: ChecklistItem): string {
    const u = i.unit ? ` ${i.unit}` : '';
    const parts: string[] = [];
    if (i.target_nominal !== null && i.target_nominal !== undefined) parts.push(`${i.target_nominal}${u}`);
    if (i.target_min !== null && i.target_min !== undefined && i.target_max !== null && i.target_max !== undefined) parts.push(`(${i.target_min} – ${i.target_max}${u})`);
    else if (i.target_min !== null && i.target_min !== undefined) parts.push(`(≥ ${i.target_min}${u})`);
    else if (i.target_max !== null && i.target_max !== undefined) parts.push(`(≤ ${i.target_max}${u})`);
    return parts.join(' ');
}
</script>

<template>
    <ol class="flex flex-col gap-3" data-test="preview">
        <li v-for="(i, n) in items" :key="n" class="rounded-lg border border-[var(--border)] p-3" data-test="preview-item">
            <p class="font-medium">{{ n + 1 }}. {{ i.label }}<span v-if="i.required" class="text-[var(--danger,#b91c1c)]" :title="t('checklists.required')"> *</span></p>
            <p v-if="i.help_text" class="text-sm text-[var(--muted)]">{{ i.help_text }}</p>
            <div class="mt-2">
                <span v-if="i.type === 'yes_no'" class="flex gap-4"><label><input type="radio" disabled> {{ t('checklists.yes') }}</label><label><input type="radio" disabled> {{ t('checklists.no') }}</label></span>
                <textarea v-else-if="i.type === 'text'" class="ui-control w-full" rows="2" disabled />
                <span v-else-if="i.type === 'measurement'" class="flex flex-wrap items-center gap-2">
                    <input class="ui-control w-32" type="number" disabled> <span>{{ i.unit }}</span>
                    <span class="text-sm text-[var(--muted)]" data-test="target">{{ t('checklists.target') }}: {{ target(i) }} · {{ t('checklists.source') }}: {{ i.source_text }}</span>
                </span>
                <span v-else class="text-sm text-[var(--muted)]">{{ t('checklists.photoHint') }}</span>
            </div>
        </li>
    </ol>
</template>

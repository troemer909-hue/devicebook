<script setup lang="ts">
import { nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ open: boolean; title: string }>();
const emit = defineEmits<{ close: [] }>();
const { t } = useI18n();
const titleId = useId();
const panel = ref<HTMLElement | null>(null);
let previous: HTMLElement | null = null;

watch(
    () => props.open,
    async (open) => {
        if (open) {
            previous = document.activeElement as HTMLElement | null;
            await nextTick();
            panel.value?.focus();
        } else {
            previous?.focus();
        }
    },
);

function onKey(e: KeyboardEvent) {
    if (e.key === 'Escape') {
        e.stopPropagation();
        emit('close');
        return;
    }
    if (e.key !== 'Tab' || !panel.value) return;
    const items = [...panel.value.querySelectorAll<HTMLElement>('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')].filter(
        (el) => !el.hasAttribute('disabled'),
    );
    if (items.length === 0) return;
    const first = items[0];
    const last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
    }
}
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="ui-overlay" @mousedown.self="emit('close')">
            <div ref="panel" class="ui-dialog" role="dialog" aria-modal="true" :aria-labelledby="titleId" tabindex="-1" @keydown="onKey">
                <div class="ui-dialog__head">
                    <h2 :id="titleId" class="ui-card__title">{{ title }}</h2>
                    <button type="button" class="ui-btn ui-btn--ghost" :aria-label="t('common.close')" @click="emit('close')">✕</button>
                </div>
                <div><slot /></div>
                <div class="ui-dialog__foot"><slot name="footer" /></div>
            </div>
        </div>
    </Teleport>
</template>

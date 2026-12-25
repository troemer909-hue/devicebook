<script setup lang="ts">
import { ref } from 'vue';

const props = defineProps<{ modelValue: string; tabs: { id: string; label: string }[]; label: string }>();
const emit = defineEmits<{ 'update:modelValue': [id: string] }>();
const list = ref<HTMLElement | null>(null);

function onKey(e: KeyboardEvent) {
    const idx = props.tabs.findIndex((t) => t.id === props.modelValue);
    let next = idx;
    if (e.key === 'ArrowRight') next = (idx + 1) % props.tabs.length;
    else if (e.key === 'ArrowLeft') next = (idx - 1 + props.tabs.length) % props.tabs.length;
    else if (e.key === 'Home') next = 0;
    else if (e.key === 'End') next = props.tabs.length - 1;
    else return;
    e.preventDefault();
    emit('update:modelValue', props.tabs[next].id);
    list.value?.querySelectorAll<HTMLElement>('[role="tab"]')[next]?.focus();
}
</script>

<template>
    <div ref="list" class="ui-tabs" role="tablist" :aria-label="label" @keydown="onKey">
        <button
            v-for="tab in tabs"
            :id="`tab-${tab.id}`"
            :key="tab.id"
            type="button"
            role="tab"
            class="ui-tab"
            :aria-selected="tab.id === modelValue"
            :tabindex="tab.id === modelValue ? 0 : -1"
            @click="emit('update:modelValue', tab.id)"
        >{{ tab.label }}</button>
    </div>
</template>

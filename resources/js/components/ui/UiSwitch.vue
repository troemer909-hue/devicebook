<script setup lang="ts">
const props = defineProps<{ modelValue: boolean; label: string; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
</script>

<template>
    <button
        type="button"
        role="switch"
        class="ui-switch"
        :aria-checked="modelValue"
        :disabled="disabled"
        @click="emit('update:modelValue', !props.modelValue)"
    >
        <span class="ui-switch__track" aria-hidden="true"><span class="ui-switch__thumb" /></span>
        <span>{{ label }}</span>
    </button>
</template>

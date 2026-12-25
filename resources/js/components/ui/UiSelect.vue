<script setup lang="ts">
import { useId } from 'vue';

defineProps<{
    modelValue: string;
    label: string;
    options: { value: string; label: string }[];
    disabled?: boolean;
}>();
defineEmits<{ 'update:modelValue': [value: string] }>();
const id = useId();
</script>

<template>
    <div class="ui-field">
        <label :for="id" class="ui-label">{{ label }}</label>
        <select
            :id="id"
            class="ui-control"
            :value="modelValue"
            :disabled="disabled"
            @change="$emit('update:modelValue', ($event.target as HTMLSelectElement).value)"
        >
            <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
    </div>
</template>

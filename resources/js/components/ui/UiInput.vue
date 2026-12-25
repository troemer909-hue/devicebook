<script setup lang="ts">
import { computed, useId } from 'vue';

const props = defineProps<{
    modelValue: string;
    label: string;
    type?: string;
    error?: string;
    hint?: string;
    required?: boolean;
    disabled?: boolean;
}>();
defineEmits<{ 'update:modelValue': [value: string] }>();

const id = useId();
const describedBy = computed(() => (props.error ? `${id}-err` : props.hint ? `${id}-hint` : undefined));
</script>

<template>
    <div class="ui-field">
        <label :for="id" class="ui-label">{{ label }}<span v-if="required" aria-hidden="true"> *</span></label>
        <input
            :id="id"
            class="ui-control"
            :type="type ?? 'text'"
            :value="modelValue"
            :required="required"
            :disabled="disabled"
            :aria-invalid="error ? true : undefined"
            :aria-describedby="describedBy"
            @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)"
        />
        <p v-if="error" :id="`${id}-err`" class="ui-error" role="alert">{{ error }}</p>
        <p v-else-if="hint" :id="`${id}-hint`" class="ui-hint">{{ hint }}</p>
    </div>
</template>

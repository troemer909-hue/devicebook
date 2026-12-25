<script setup lang="ts">
import { computed, useId } from 'vue';

const props = defineProps<{ modelValue: string; label: string; error?: string; rows?: number; disabled?: boolean }>();
defineEmits<{ 'update:modelValue': [value: string] }>();
const id = useId();
const describedBy = computed(() => (props.error ? `${id}-err` : undefined));
</script>

<template>
    <div class="ui-field">
        <label :for="id" class="ui-label">{{ label }}</label>
        <textarea
            :id="id"
            class="ui-control"
            style="min-height: 96px; padding-block: 10px"
            :rows="rows ?? 4"
            :value="modelValue"
            :disabled="disabled"
            :aria-invalid="error ? true : undefined"
            :aria-describedby="describedBy"
            @input="$emit('update:modelValue', ($event.target as HTMLTextAreaElement).value)"
        />
        <p v-if="error" :id="`${id}-err`" class="ui-error" role="alert">{{ error }}</p>
    </div>
</template>

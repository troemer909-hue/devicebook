<script setup lang="ts">
withDefaults(defineProps<{
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
    type?: 'button' | 'submit';
    disabled?: boolean;
    loading?: boolean;
}>(), { variant: 'secondary', type: 'button', disabled: false, loading: false });
defineEmits<{ click: [event: MouseEvent] }>();
</script>

<template>
    <button
        :type="type"
        :disabled="disabled || loading"
        :aria-busy="loading || undefined"
        :class="['ui-btn', `ui-btn--${variant}`]"
        @click="$emit('click', $event)"
    >
        <span v-if="loading" class="ui-spinner" aria-hidden="true" />
        <slot />
    </button>
</template>

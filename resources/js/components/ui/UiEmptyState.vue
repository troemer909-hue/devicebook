<script setup lang="ts">
defineProps<{ title: string; text?: string }>();
</script>

<template>
    <div class="ui-empty">
        <p class="ui-empty__title">{{ title }}</p>
        <p v-if="text" class="ui-hint">{{ text }}</p>
        <slot />
    </div>
</template>

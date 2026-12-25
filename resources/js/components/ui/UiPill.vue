<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'ok' | 'soon' | 'over' | 'na' | 'lock' | 'svc' }>(), { tone: 'na' });
</script>

<template>
    <span :class="['pill', tone]"><slot /></span>
</template>

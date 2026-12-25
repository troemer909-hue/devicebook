<script setup lang="ts">
defineProps<{ title?: string }>();
</script>

<template>
    <section class="ui-card">
        <h2 v-if="title" class="ui-card__title">{{ title }}</h2>
        <slot />
    </section>
</template>

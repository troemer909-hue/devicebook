<script setup lang="ts">
defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <header class="ui-pagehead">
        <div>
            <h1 class="ui-pagehead__title">{{ title }}</h1>
            <p v-if="subtitle" class="ui-hint">{{ subtitle }}</p>
        </div>
        <div class="ui-pagehead__actions"><slot name="actions" /></div>
    </header>
</template>

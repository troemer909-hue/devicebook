<script setup lang="ts">
import { useI18n } from 'vue-i18n';
const { t } = useI18n();
</script>

<template>
    <section>
        <h1 class="m-0 text-3xl font-bold tracking-tight">{{ t('dashboard.title') }}</h1>
        <p class="mt-3 text-[var(--muted)]">{{ t('dashboard.placeholder') }}</p>
    </section>
</template>

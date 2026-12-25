<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import UiEmptyState from '../components/ui/UiEmptyState.vue';

const { t } = useI18n();
</script>

<template>
    <UiEmptyState :title="t('comingSoon.title')" :text="t('comingSoon.text')" />
</template>

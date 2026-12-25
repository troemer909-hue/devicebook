<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import UiEmptyState from '../../components/ui/UiEmptyState.vue';
import UiButton from '../../components/ui/UiButton.vue';

const { t } = useI18n();
</script>

<template>
    <UiEmptyState :title="t('errors.forbiddenTitle')" :text="t('errors.forbiddenText')">
        <RouterLink :to="{ name: 'dashboard' }"><UiButton variant="primary">{{ t('errors.toDashboard') }}</UiButton></RouterLink>
    </UiEmptyState>
</template>

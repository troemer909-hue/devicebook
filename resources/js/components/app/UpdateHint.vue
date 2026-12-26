<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { applyUpdate, updateReady } from '../../composables/pwa';

const { t } = useI18n();
</script>

<template>
    <div v-if="updateReady" class="fixed bottom-4 left-4 z-30 flex items-center gap-3 rounded-lg border p-3 shadow-lg" style="background: var(--surface); border-color: var(--line3)" role="status" data-test="update-hint">
        <span>{{ t('pwa.updateReady') }}</span>
        <button type="button" class="min-h-11 rounded-lg border px-3 font-medium" data-test="update-now" @click="applyUpdate">{{ t('pwa.reload') }}</button>
    </div>
</template>

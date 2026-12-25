<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { useToastStore } from '../../stores/toast';

const toasts = useToastStore();
const { t } = useI18n();
</script>

<template>
    <div class="ui-toaster" aria-live="polite">
        <div v-for="item in toasts.items" :key="item.id" :class="['ui-toast', `ui-toast--${item.tone}`]" role="status">
            <span>{{ item.message }}</span>
            <button type="button" class="ui-btn ui-btn--ghost" :aria-label="t('common.close')" @click="toasts.dismiss(item.id)">✕</button>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useAuthStore } from '../../stores/auth';

const { t, d } = useI18n();
const auth = useAuthStore();
const access = computed(() => auth.user?.support_access ?? null);
</script>

<template>
    <div v-if="access" role="status" class="px-4 py-2 text-sm font-semibold" style="background: var(--warn-bg, #FFF1D6); color: var(--warn-ink, #7A4B00)">
        {{ t('shell.supportActive', { until: d(new Date(access.until), 'short') }) }}
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../../stores/auth';
import UiButton from '../ui/UiButton.vue';

const { t, d } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const access = computed(() => auth.user?.support_access ?? null);

async function leave() {
    await auth.leaveSupport();
    await router.push({ name: 'tenants' });
}
</script>

<template>
    <div v-if="access" role="status" class="flex flex-wrap items-center gap-3 px-4 py-2 text-sm font-semibold" style="background: var(--warn-bg, #FFF1D6); color: var(--warn-ink, #7A4B00)">
        <span>{{ t('shell.supportActive', { until: d(new Date(access.until), 'short') }) }}</span>
        <span v-if="access.tenant?.name">{{ t('shell.supportTenant', { name: access.tenant.name }) }}</span>
        <UiButton v-if="auth.user?.is_platform_admin" data-test="support-leave" @click="leave">{{ t('shell.supportLeave') }}</UiButton>
    </div>
</template>

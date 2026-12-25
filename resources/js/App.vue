<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import AppShell from './layouts/AppShell.vue';
import AuthLayout from './layouts/AuthLayout.vue';
import { useAuthStore } from './stores/auth';

const { t } = useI18n();
const route = useRoute();
const auth = useAuthStore();

const layout = computed(() => route.meta.layout ?? (auth.isAuthenticated ? 'app' : 'auth'));
</script>

<template>
    <p v-if="!auth.ready" role="status" class="p-8 text-[var(--muted)]">{{ t('common.loading') }}</p>
    <component :is="layout === 'app' ? AppShell : AuthLayout" v-else>
        <RouterView />
    </component>
</template>

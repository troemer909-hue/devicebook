<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';
import UiTabs from '../ui/UiTabs.vue';

const props = defineProps<{ active: 'models' | 'manufacturers' | 'categories' | 'types' | 'checklists' }>();
const { t } = useI18n();
const router = useRouter();
const ROUTES = { models: 'catalog', manufacturers: 'catalog-manufacturers', categories: 'catalog-categories', types: 'device-types', checklists: 'checklists' } as const;
const tabs = computed(() => (Object.keys(ROUTES) as (keyof typeof ROUTES)[]).map((id) => ({ id, label: t(`catalog.tabs.${id}`) })));
function go(id: string) {
    if (id !== props.active) void router.push({ name: ROUTES[id as keyof typeof ROUTES] });
}
</script>

<template>
    <UiTabs :model-value="active" :tabs="tabs" :label="t('nav.catalog')" class="mb-4" data-test="catalog-nav" @update:model-value="go" />
</template>

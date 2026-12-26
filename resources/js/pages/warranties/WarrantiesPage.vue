<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import WarrantiesPanel from './WarrantiesPanel.vue';

const { t } = useI18n();
</script>

<template>
    <section>
        <UiPageHeader :title="t('warr.title')" :subtitle="t('warr.subtitle')" />
        <WarrantiesPanel />
    </section>
</template>

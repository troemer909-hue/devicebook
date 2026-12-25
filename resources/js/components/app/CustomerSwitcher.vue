<script setup lang="ts">
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useAuthStore } from '../../stores/auth';
import { useOrganizationStore } from '../../stores/organizations';

/** Kundenumschalter für Servicemitarbeiter mit Zugriff auf mehrere Kunden. */
const { t } = useI18n();
const auth = useAuthStore();
const orgs = useOrganizationStore();

const allowed = computed(() => auth.can('organizations.view'));
watch(allowed, (v) => { if (v && !orgs.loaded) void orgs.load(); }, { immediate: true });

const visible = computed(() => allowed.value && orgs.items.length > 1);
const options = computed(() => [{ value: '', label: t('shell.allCustomers') }, ...orgs.items.map((o) => ({ value: o.id, label: o.name }))]);
</script>

<template>
    <select
        v-if="visible"
        :value="orgs.activeId ?? ''"
        class="min-h-11 rounded-lg border px-3 text-sm"
        style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
        :aria-label="t('shell.customer')"
        @change="orgs.select(($event.target as HTMLSelectElement).value || null)"
    >
        <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
    </select>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api } from '../../api/client';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiSwitch from '../../components/ui/UiSwitch.vue';

interface Pref { category: string; channel: string; enabled: boolean; frequency: string }

/** Einstellungen je Kategorie und Kanal (DB-089/090); E-Mail zusätzlich sofort oder täglich gesammelt. */
const { t } = useI18n();
const toast = useToastStore();
const prefs = ref<Pref[]>([]);
const loading = ref(true);
const failed = ref(false);
const categories = computed(() => [...new Set(prefs.value.map((p) => p.category))]);
const get = (c: string, ch: string) => prefs.value.find((p) => p.category === c && p.channel === ch)!;

async function load() {
    loading.value = true;
    failed.value = false;
    try { prefs.value = (await api<{ data: Pref[] }>('GET', '/api/v1/notification-preferences')).data; } catch { failed.value = true; } finally { loading.value = false; }
}
async function save() {
    try {
        prefs.value = (await api<{ data: Pref[] }>('PUT', '/api/v1/notification-preferences', { preferences: prefs.value })).data;
        toast.push(t('common.saved'), 'ok');
    } catch { toast.push(t('notif.saveFailed'), 'error'); }
}
onMounted(load);
</script>

<template>
    <section>
        <UiPageHeader :title="t('notif.settingsTitle')" :subtitle="t('notif.settingsSubtitle')" />
        <p v-if="loading" role="status">{{ t('common.loading') }}</p>
        <div v-else-if="failed" role="alert" class="flex items-center gap-3"><span>{{ t('notif.loadFailed') }}</span><UiButton @click="load">{{ t('common.retry') }}</UiButton></div>
        <form v-else class="flex max-w-2xl flex-col gap-4" @submit.prevent="save">
            <fieldset v-for="c in categories" :key="c" class="rounded-lg border p-4" style="border-color: var(--line3)" :data-test="`cat-${c}`">
                <legend class="px-1 font-semibold">{{ t(`notif.categories.${c}`) }}</legend>
                <div class="flex flex-wrap items-center gap-4">
                    <UiSwitch v-model="get(c, 'in_app').enabled" :label="t('notif.channels.in_app')" />
                    <UiSwitch v-model="get(c, 'email').enabled" :label="t('notif.channels.email')" />
                    <label v-if="get(c, 'email').enabled" class="flex items-center gap-2 text-sm">
                        {{ t('notif.frequency') }}
                        <select v-model="get(c, 'email').frequency" class="min-h-11 rounded-lg border px-2" style="background: var(--surface); border-color: var(--line3); color: var(--ink)">
                            <option value="immediate">{{ t('notif.immediate') }}</option>
                            <option value="daily">{{ t('notif.daily') }}</option>
                        </select>
                    </label>
                </div>
            </fieldset>
            <div><UiButton variant="primary" type="submit" data-test="save">{{ t('common.save') }}</UiButton></div>
        </form>
    </section>
</template>

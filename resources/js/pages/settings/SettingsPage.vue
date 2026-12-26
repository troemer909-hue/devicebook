<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiCheckbox from '../../components/ui/UiCheckbox.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiSwitch from '../../components/ui/UiSwitch.vue';

interface Ai { available: boolean; licensed: boolean; approved: boolean; enabled: boolean; usable: boolean; consent_at: string | null; quota: number; used: number; consent_notice: string }
interface Bz { available: boolean; enabled: boolean }

/** Mandanteneinstellungen (DB-100): KI-Übersetzung nur aktivierbar, wenn lizenziert und freigegeben; Änderungen stehen im Änderungsprotokoll. Zugriff über Berechtigungen. */
const { t } = useI18n();
const auth = useAuthStore();
const toast = useToastStore();
const ai = ref<Ai | null>(null);
const bz = ref<Bz | null>(null);
const consent = ref(false);
const failed = ref(false);
const manage = computed(() => auth.can('settings.manage'));

async function load() {
    try {
        ai.value = (await api<{ data: Ai }>('GET', '/api/v1/settings/ai-translation')).data;
        consent.value = ai.value.consent_at !== null;
        bz.value = (await api<{ data: Bz }>('GET', '/api/v1/integrations/bizzify')).data;
    } catch { failed.value = true; }
}
async function saveAi(enabled: boolean) {
    try {
        ai.value = (await api<{ data: Ai }>('PUT', '/api/v1/settings/ai-translation', { enabled, consent: consent.value })).data;
        toast.push(t('common.saved'), 'ok');
    } catch (e) { toast.push(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t('auth.genericError'), 'error'); }
}
async function saveBizzify(enabled: boolean) {
    try { bz.value = (await api<{ data: Bz }>('PUT', '/api/v1/integrations/bizzify', { enabled })).data; toast.push(t('common.saved'), 'ok'); } catch (e) {
        toast.push(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : t('auth.genericError'), 'error');
    }
}
onMounted(load);
</script>

<template>
    <section>
        <UiPageHeader :title="t('set.title')" :subtitle="t('set.subtitle')" />
        <p v-if="failed" role="alert">{{ t('set.loadFailed') }} <UiButton @click="load">{{ t('common.retry') }}</UiButton></p>
        <div class="flex max-w-2xl flex-col gap-6">
            <section class="rounded-lg border p-4" style="border-color: var(--line3)">
                <h2 class="mt-0 text-base">{{ t('set.notifications') }}</h2>
                <RouterLink to="/einstellungen/benachrichtigungen">{{ t('set.notificationsLink') }}</RouterLink>
            </section>
            <section v-if="auth.can('users.view')" class="rounded-lg border p-4" style="border-color: var(--line3)">
                <h2 class="mt-0 text-base">{{ t('set.temporary') }}</h2>
                <RouterLink to="/zeitzugaenge" data-test="temp-link">{{ t('set.temporaryLink') }}</RouterLink>
            </section>
            <section v-if="ai" class="rounded-lg border p-4" style="border-color: var(--line3)" data-test="ai">
                <h2 class="mt-0 text-base">{{ t('set.ai') }}</h2>
                <p v-if="!ai.available" data-test="ai-unavailable">{{ !ai.licensed ? t('set.aiNotLicensed') : t('set.aiNotApproved') }}</p>
                <template v-else>
                    <p class="whitespace-pre-wrap text-sm" data-test="ai-notice">{{ ai.consent_notice }}</p>
                    <UiCheckbox v-model="consent" :label="t('set.aiConsent')" :disabled="!manage" data-test="ai-consent" />
                    <p class="text-sm">{{ t('set.aiQuota', { used: ai.used, quota: ai.quota }) }}</p>
                    <UiSwitch :model-value="ai.enabled" :label="t('set.aiEnable')" :disabled="!manage" data-test="ai-switch" @update:model-value="saveAi" />
                </template>
            </section>
            <section v-if="bz && bz.available" class="rounded-lg border p-4" style="border-color: var(--line3)" data-test="bizzify">
                <h2 class="mt-0 text-base">{{ t('set.bizzify') }}</h2>
                <p class="text-sm">{{ t('set.bizzifyHint') }}</p>
                <UiSwitch :model-value="bz.enabled" :label="t('set.bizzifyEnable')" :disabled="!manage" data-test="bz-switch" @update:model-value="saveBizzify" />
            </section>
        </div>
    </section>
</template>

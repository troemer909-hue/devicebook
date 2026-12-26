<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, ApiError } from '../../api/client';
import { useAuthStore } from '../../stores/auth';
import UiButton from '../ui/UiButton.vue';

/** Übersetzen auf Klick (DB-096): nie automatisch. Vor der ersten Nutzung steht der Hinweis, danach Original/Übersetzung umschaltbar und als maschinell gekennzeichnet. */
const props = defineProps<{ sourceType: string; sourceId: string; field: string; original: string; originalAuthoritative?: boolean }>();
const { t, locale } = useI18n();
const auth = useAuthStore();
const state = ref<'idle' | 'notice' | 'loading' | 'done'>('idle');
const showOriginal = ref(false);
const translated = ref('');
const error = ref('');
let noticeSeen = false;
const notice = ref('');

async function start() {
    error.value = '';
    if (!noticeSeen) {
        try { notice.value = (await api<{ data: { consent_notice: string } }>('GET', '/api/v1/settings/ai-translation')).data.consent_notice; } catch { notice.value = t('ai.noticeFallback'); }
        state.value = 'notice';
        return;
    }
    await run();
}
async function confirm() { noticeSeen = true; await run(); }
async function run() {
    state.value = 'loading';
    try {
        const r = await api<{ data: { text: string } }>('POST', '/api/v1/translations', { source_type: props.sourceType, source_id: props.sourceId, field: props.field, target_language: String(locale.value) });
        translated.value = r.data.text;
        showOriginal.value = false;
        state.value = 'done';
    } catch (e) {
        error.value = e instanceof ApiError ? (e.status === 429 ? t('ai.quota') : e.status === 503 ? t('ai.unavailable') : (Object.values(e.errors)[0]?.[0] ?? e.message)) : t('auth.genericError');
        state.value = 'idle';
    }
}
</script>

<template>
    <div v-if="auth.can('translations.use')" class="mt-1 text-sm" data-test="translate">
        <p class="m-0 whitespace-pre-wrap" data-test="text">{{ state === 'done' && !showOriginal ? translated : original }}</p>
        <p v-if="state === 'done' && !showOriginal" class="m-0 text-xs" style="color: var(--muted)" data-test="machine">{{ t('ai.machineLabel') }}</p>
        <p v-if="originalAuthoritative" class="m-0 text-xs" style="color: var(--muted)" data-test="authoritative">{{ t('ai.originalAuthoritative') }}</p>
        <div v-if="state === 'notice'" class="my-1 rounded border p-2" style="border-color: var(--line3)" role="alertdialog" :aria-label="t('ai.noticeTitle')" data-test="notice">
            <p class="m-0">{{ notice }}</p>
            <div class="mt-2 flex gap-2"><UiButton variant="primary" data-test="confirm" @click="confirm">{{ t('ai.confirm') }}</UiButton><UiButton @click="state = 'idle'">{{ t('common.cancel') }}</UiButton></div>
        </div>
        <p v-if="error" role="alert" class="m-0" data-test="error">{{ error }}</p>
        <button v-if="state === 'idle'" type="button" class="underline" data-test="translate-btn" @click="start">{{ t('ai.translate') }}</button>
        <span v-else-if="state === 'loading'" role="status">{{ t('common.loading') }}</span>
        <button v-else-if="state === 'done'" type="button" class="underline" data-test="toggle" @click="showOriginal = !showOriginal">{{ showOriginal ? t('ai.showTranslation') : t('ai.showOriginal') }}</button>
    </div>
    <p v-else class="m-0 whitespace-pre-wrap text-sm">{{ original }}</p>
</template>

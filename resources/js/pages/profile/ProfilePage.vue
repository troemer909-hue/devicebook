<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '../../api/client';
import { LOCALES, type AppLocale } from '../../i18n';
import { useAuthStore, type MfaSetupData } from '../../stores/auth';
import { useThemeStore, type ThemePreference } from '../../stores/theme';
import { useToastStore } from '../../stores/toast';
import UiButton from '../../components/ui/UiButton.vue';
import UiCard from '../../components/ui/UiCard.vue';
import UiInput from '../../components/ui/UiInput.vue';
import UiPageHeader from '../../components/ui/UiPageHeader.vue';
import UiSelect from '../../components/ui/UiSelect.vue';

/** Eigenes Profil: Sprache, Darstellung und zweiter Faktor. */
const { t } = useI18n();
const auth = useAuthStore();
const theme = useThemeStore();
const toast = useToastStore();

const languageOptions = LOCALES.map((l) => ({ value: l, label: l.toUpperCase() }));
const themeOptions = computed(() => [
    { value: 'system', label: t('profile.themeSystem') },
    { value: 'light', label: t('profile.themeLight') },
    { value: 'dark', label: t('profile.themeDark') },
]);

const password = ref('');
const code = ref('');
const error = ref('');
const busy = ref(false);
const codes = ref<string[] | null>(null);
const codesIntro = ref('');
const setup = ref<MfaSetupData | null>(null);

async function changeLanguage(value: string) {
    try {
        await auth.updateProfile({ locale: value as AppLocale });
        toast.push(t('common.saved'), 'ok');
    } catch {
        toast.push(t('auth.genericError'), 'error');
    }
}

function changeTheme(value: string) {
    theme.set(value as ThemePreference);
}

async function guarded(action: () => Promise<void>) {
    error.value = '';
    busy.value = true;
    try {
        await action();
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 422 ? t('profile.mfaWrongPassword') : t('auth.genericError');
    } finally {
        busy.value = false;
        password.value = '';
    }
}

const renew = () => guarded(async () => {
    codes.value = await auth.regenerateRecoveryCodes(password.value);
    codesIntro.value = t('profile.newCodes');
});

const disable = () => guarded(async () => {
    await auth.disableMfa(password.value);
    codes.value = null;
    toast.push(t('profile.mfaDisabled'), 'ok');
});

async function beginSetup() {
    error.value = '';
    try {
        setup.value = await auth.startMfaSetup();
    } catch {
        error.value = t('auth.genericError');
    }
}

async function confirmSetup() {
    error.value = '';
    busy.value = true;
    try {
        codes.value = await auth.confirmMfaSetup(code.value.replace(/\s+/g, ''));
        codesIntro.value = t('profile.mfaEnabledDone');
        setup.value = null;
        code.value = '';
        await auth.fetchMe();
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 422 ? t('auth.mfaFail') : t('auth.genericError');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section v-if="auth.user">
        <UiPageHeader :title="t('profile.title')" :subtitle="t('profile.subtitle')" />
        <div class="grid max-w-3xl gap-6">
            <UiCard :title="t('profile.account')">
                <p class="m-0 font-medium" data-test="name">{{ auth.user.name }}</p>
                <p class="m-0 mb-4 text-sm text-[var(--muted)]">{{ auth.user.email }}</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <UiSelect :model-value="auth.user.locale" :label="t('profile.language')" :options="languageOptions" data-test="language" @update:model-value="changeLanguage" />
                    <UiSelect :model-value="theme.preference" :label="t('profile.theme')" :options="themeOptions" data-test="theme" @update:model-value="changeTheme" />
                </div>
                <p class="ui-hint mt-2">{{ t('profile.languageHint') }}</p>
            </UiCard>

            <UiCard :title="t('profile.security')">
                <p class="m-0 mb-3" data-test="mfa-state">{{ auth.user.mfa_enabled ? t('profile.mfaOn') : t('profile.mfaOff') }}</p>

                <template v-if="codes">
                    <p class="m-0 mb-2">{{ codesIntro }}</p>
                    <ul class="m-0 mb-4 grid list-none grid-cols-2 gap-2 p-0 font-mono text-sm" data-test="recovery-codes">
                        <li v-for="c in codes" :key="c">{{ c }}</li>
                    </ul>
                </template>

                <template v-if="auth.user.mfa_enabled">
                    <div class="flex flex-col gap-3">
                        <UiInput v-model="password" type="password" :label="t('profile.mfaPassword')" :error="error" />
                        <div class="flex flex-wrap gap-2">
                            <UiButton :disabled="!password" :loading="busy" data-test="renew" @click="renew">{{ t('profile.mfaRenew') }}</UiButton>
                            <UiButton v-if="!auth.user.mfa_required" variant="danger" :disabled="!password" :loading="busy" data-test="disable" @click="disable">{{ t('profile.mfaDisable') }}</UiButton>
                        </div>
                        <p v-if="auth.user.mfa_required" class="ui-hint m-0">{{ t('profile.mfaRequired') }}</p>
                    </div>
                </template>
                <template v-else-if="setup">
                    <p class="m-0 mb-2 text-sm">{{ t('profile.mfaScan') }}</p>
                    <!-- SVG vom eigenen Server (aus der otpauth-URI), keine Fremdinhalte -->
                    <div class="mx-auto mb-3 w-48 rounded-lg bg-white p-2" data-test="qr" v-html="setup.qr_svg" />
                    <p class="m-0 mb-3 text-sm"><span class="text-[var(--muted)]">{{ t('auth.mfaSecret') }}:</span> <code>{{ setup.secret }}</code></p>
                    <form novalidate class="flex flex-col gap-3" @submit.prevent="confirmSetup">
                        <UiInput v-model="code" :label="t('profile.mfaConfirmCode')" required :error="error" />
                        <UiButton type="submit" variant="primary" :loading="busy" :disabled="!code">{{ t('auth.mfaSetupSubmit') }}</UiButton>
                    </form>
                </template>
                <template v-else>
                    <UiButton variant="primary" data-test="setup" @click="beginSetup">{{ t('profile.mfaSetup') }}</UiButton>
                    <p v-if="error" role="alert" class="mt-2">{{ error }}</p>
                </template>
            </UiCard>
        </div>
    </section>
</template>

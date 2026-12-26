<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { LOCALES, setLocale, type AppLocale } from '../i18n';
import { visibleNavigation } from '../navigation';
import { useAuthStore } from '../stores/auth';
import { useOrganizationStore } from '../stores/organizations';
import { useThemeStore } from '../stores/theme';
import CustomerSwitcher from '../components/app/CustomerSwitcher.vue';
import UpdateHint from '../components/app/UpdateHint.vue';
import NotificationBell from '../components/app/NotificationBell.vue';
import SupportBanner from '../components/app/SupportBanner.vue';
import UiToaster from '../components/ui/UiToaster.vue';

const { t, locale } = useI18n();
const theme = useThemeStore();
const auth = useAuthStore();
const orgs = useOrganizationStore();
const route = useRoute();
const router = useRouter();

const items = computed(() => visibleNavigation((p) => auth.can(p), undefined, auth.user?.tenant?.operating_mode === 'own_operation'));

function isActive(path: string): boolean {
    return path === '/' ? route.path === '/' : route.path.startsWith(path);
}

async function signOut() {
    await auth.logout();
    orgs.reset();
    await router.push({ name: 'login' });
}
</script>

<template>
    <div>
        <a href="#main" class="sr-only focus:not-sr-only">{{ t('shell.skip') }}</a>
        <SupportBanner />
        <div class="flex min-h-screen flex-wrap">
            <aside class="flex min-w-[220px] max-w-[260px] flex-[1_1_232px] flex-col gap-4 px-3.5 py-5" style="background: var(--side)">
                <div class="px-2 text-base font-bold text-white">{{ t('app.name') }}</div>
                <nav class="flex flex-col gap-0.5" :aria-label="t('shell.navigation')">
                    <RouterLink
                        v-for="item in items"
                        :key="item.key"
                        :to="item.path"
                        class="rounded-lg px-3 py-2 text-sm font-medium"
                        :aria-current="isActive(item.path) ? 'page' : undefined"
                        :style="{ color: isActive(item.path) ? '#fff' : '#C5CFE0', background: isActive(item.path) ? '#22344F' : 'transparent' }"
                    >{{ t('nav.' + item.key) }}</RouterLink>
                </nav>
            </aside>
            <div class="min-w-0 flex-[999_1_560px] px-8 py-6">
                <header class="mb-6 flex flex-wrap items-center justify-end gap-2">
                    <CustomerSwitcher />
                    <NotificationBell v-if="auth.user" />
                    <select
                        :value="locale"
                        class="min-h-11 rounded-lg border px-3 text-sm"
                        style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
                        :aria-label="t('shell.language')"
                        @change="setLocale(($event.target as HTMLSelectElement).value as AppLocale)"
                    >
                        <option v-for="l in LOCALES" :key="l" :value="l">{{ l.toUpperCase() }}</option>
                    </select>
                    <button
                        class="min-h-11 rounded-lg border px-3.5 text-sm font-medium"
                        style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
                        @click="theme.toggle()"
                    >◐ {{ theme.dark ? t('theme.light') : t('theme.dark') }}</button>
                    <RouterLink
                        to="/profil"
                        class="inline-flex min-h-11 items-center rounded-lg border px-3.5 text-sm font-medium"
                        style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
                        data-test="profile-link"
                    >{{ t('shell.profile') }}</RouterLink>
                    <button
                        class="min-h-11 rounded-lg border px-3.5 text-sm font-medium"
                        style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
                        :title="auth.user?.email"
                        @click="signOut"
                    >{{ t('shell.signOut') }}</button>
                </header>
                <main id="main">
                    <slot />
                </main>
                <UiToaster />
                <UpdateHint />
            </div>
        </div>
    </div>
</template>

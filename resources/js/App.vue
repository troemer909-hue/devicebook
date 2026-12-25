<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { LOCALES, setLocale, type AppLocale } from './i18n';
import { useThemeStore } from './stores/theme';
import UiToaster from './components/ui/UiToaster.vue';

const { t, locale } = useI18n();
const theme = useThemeStore();
const nav = ['dashboard', 'devices', 'catalog', 'sites', 'maintenance', 'inspections', 'service', 'documents', 'warranties', 'users', 'settings'];
</script>

<template>
    <div class="flex min-h-screen flex-wrap">
        <aside class="flex min-w-[220px] max-w-[260px] flex-[1_1_232px] flex-col gap-4 px-3.5 py-5" style="background: var(--side)">
            <div class="px-2 text-base font-bold text-white">{{ t('app.name') }}</div>
            <nav class="flex flex-col gap-0.5">
                <a
                    v-for="(item, i) in nav"
                    :key="item"
                    href="#"
                    class="rounded-lg px-3 py-2 text-sm font-medium"
                    :style="{ color: i === 0 ? '#fff' : '#C5CFE0', background: i === 0 ? '#22344F' : 'transparent' }"
                >{{ t('nav.' + item) }}</a>
            </nav>
        </aside>
        <main class="min-w-0 flex-[999_1_560px] px-8 py-6">
            <header class="mb-6 flex flex-wrap items-center justify-end gap-2">
                <select
                    :value="locale"
                    class="min-h-11 rounded-lg border px-3 text-sm"
                    style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
                    aria-label="Language"
                    @change="setLocale(($event.target as HTMLSelectElement).value as AppLocale)"
                >
                    <option v-for="l in LOCALES" :key="l" :value="l">{{ l.toUpperCase() }}</option>
                </select>
                <button
                    class="min-h-11 rounded-lg border px-3.5 text-sm font-medium"
                    style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
                    @click="theme.toggle()"
                >◐ {{ theme.dark ? t('theme.light') : t('theme.dark') }}</button>
            </header>
            <RouterView />
            <UiToaster />
        </main>
    </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { LOCALES, setLocale, type AppLocale } from '../i18n';

const { t, locale } = useI18n();
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center gap-6 px-4 py-10">
        <div class="text-xl font-bold">{{ t('app.name') }}</div>
        <main id="main" class="w-full max-w-md rounded-2xl border p-6" style="background: var(--surface); border-color: var(--line3)">
            <slot />
        </main>
        <select
            :value="locale"
            class="min-h-11 rounded-lg border px-3 text-sm"
            style="background: var(--surface); border-color: var(--line3); color: var(--ink)"
            :aria-label="t('shell.language')"
            @change="setLocale(($event.target as HTMLSelectElement).value as AppLocale)"
        >
            <option v-for="l in LOCALES" :key="l" :value="l">{{ l.toUpperCase() }}</option>
        </select>
    </div>
</template>

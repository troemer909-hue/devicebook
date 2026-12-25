import { createI18n } from 'vue-i18n';
import de from './locales/de.json';
import en from './locales/en.json';
import ru from './locales/ru.json';
import tr from './locales/tr.json';

export const LOCALES = ['de', 'en', 'ru', 'tr'] as const;
export type AppLocale = (typeof LOCALES)[number];

const stored = typeof localStorage !== 'undefined' ? localStorage.getItem('db-locale') : null;
const initial: AppLocale = LOCALES.includes(stored as AppLocale) ? (stored as AppLocale) : 'de';

export const i18n = createI18n({
    legacy: false,
    locale: initial,
    fallbackLocale: 'en',
    messages: { de, en, ru, tr },
    datetimeFormats: Object.fromEntries(LOCALES.map((l) => [l, { short: { dateStyle: 'short', timeStyle: 'short' } }])) as never,
});

export function setLocale(locale: AppLocale): void {
    i18n.global.locale.value = locale;
    localStorage.setItem('db-locale', locale);
    document.documentElement.lang = locale;
}

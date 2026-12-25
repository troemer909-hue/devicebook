import { defineStore } from 'pinia';

export type ThemePreference = 'system' | 'light' | 'dark';

const KEY = 'db-theme';

function systemDark(): boolean {
    return typeof window !== 'undefined' && (window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false);
}

export const useThemeStore = defineStore('theme', {
    state: () => ({ dark: false, preference: 'system' as ThemePreference }),
    actions: {
        init() {
            const stored = localStorage.getItem(KEY);
            if (stored === 'light' || stored === 'dark' || stored === 'system') this.preference = stored;
            else {
                // frühere Fassung speicherte nur „dunkel ja/nein“
                const legacy = localStorage.getItem('db-dark');
                this.preference = legacy === null ? 'system' : legacy === '1' ? 'dark' : 'light';
            }
            this.apply();
        },
        set(preference: ThemePreference) {
            this.preference = preference;
            localStorage.setItem(KEY, preference);
            this.apply();
        },
        toggle() {
            this.set(this.dark ? 'light' : 'dark');
        },
        apply() {
            this.dark = this.preference === 'system' ? systemDark() : this.preference === 'dark';
            document.documentElement.classList.toggle('dark', this.dark);
        },
    },
});

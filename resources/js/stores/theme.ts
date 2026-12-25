import { defineStore } from 'pinia';

export const useThemeStore = defineStore('theme', {
    state: () => ({ dark: false }),
    actions: {
        init() {
            const stored = localStorage.getItem('db-dark');
            this.dark = stored === null ? window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false : stored === '1';
            this.apply();
        },
        toggle() {
            this.dark = !this.dark;
            localStorage.setItem('db-dark', this.dark ? '1' : '0');
            this.apply();
        },
        apply() {
            document.documentElement.classList.toggle('dark', this.dark);
        },
    },
});

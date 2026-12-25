import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useThemeStore } from './theme';

function matchMedia(dark: boolean) {
    vi.stubGlobal('matchMedia', () => ({ matches: dark }));
    window.matchMedia = (() => ({ matches: dark })) as never;
}

beforeEach(() => {
    setActivePinia(createPinia());
    localStorage.clear();
    document.documentElement.classList.remove('dark');
});
afterEach(() => vi.unstubAllGlobals());

describe('Darstellung', () => {
    it('folgt standardmäßig dem Gerät', () => {
        matchMedia(true);
        const s = useThemeStore();
        s.init();
        expect(s.preference).toBe('system');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        matchMedia(false);
        s.apply();
        expect(document.documentElement.classList.contains('dark')).toBe(false);
    });

    it('speichert die Wahl und liest sie beim Start', () => {
        matchMedia(false);
        const s = useThemeStore();
        s.set('dark');
        expect(localStorage.getItem('db-theme')).toBe('dark');
        setActivePinia(createPinia());
        const again = useThemeStore();
        again.init();
        expect(again.preference).toBe('dark');
        expect(again.dark).toBe(true);
    });

    it('übernimmt die frühere Einstellung „db-dark“', () => {
        matchMedia(false);
        localStorage.setItem('db-dark', '1');
        const s = useThemeStore();
        s.init();
        expect(s.preference).toBe('dark');
    });

    it('toggle wechselt zwischen hell und dunkel', () => {
        matchMedia(false);
        const s = useThemeStore();
        s.init();
        s.toggle();
        expect(s.dark).toBe(true);
        s.toggle();
        expect(s.dark).toBe(false);
        expect(s.preference).toBe('light');
    });
});

import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';
import { i18n } from '../i18n';
import { createAppRouter } from '../router';
import { useAuthStore, type SessionUser } from '../stores/auth';
import App from '../App.vue';

const base: SessionUser = {
    id: '1', name: 'Test', email: 'a@example.test', locale: 'de', tenant: { id: 't', name: 'T' }, organization_scope: 'all',
    organization_ids: null, is_platform_admin: false, mfa_enabled: false, mfa_required: false, permissions: [], support_access: null,
};

function mockApi(user: SessionUser | null, orgs: { id: string; name: string; type: string }[] = []) {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
        if (url === '/api/v1/me') return user ? { status: 200, ok: true, json: async () => ({ data: user }) } : { status: 401, ok: false, statusText: '', json: async () => ({}) };
        if (url === '/api/v1/organizations') return { status: 200, ok: true, json: async () => ({ data: orgs }) };
        return { status: 200, ok: true, json: async () => ({}) };
    }));
}

async function mountAt(path: string) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const router = createAppRouter(createMemoryHistory());
    router.push(path);
    await router.isReady();
    const w = mount(App, { global: { plugins: [pinia, router, i18n] } });
    await flushPromises();
    return { w, router, auth: useAuthStore() };
}

beforeEach(() => {
    localStorage.clear();
    i18n.global.locale.value = 'de';
});
afterEach(() => vi.unstubAllGlobals());

describe('App-Shell', () => {
    it('nicht angemeldet: Anmeldeseite statt Shell, kein Menü', async () => {
        mockApi(null);
        const { w, router } = await mountAt('/geraete');
        expect(router.currentRoute.value.name).toBe('login');
        expect(w.find('nav').exists()).toBe(false);
        expect(w.find('input[type=password]').exists()).toBe(true);
    });

    it('Menüpunkte ohne Berechtigung fehlen', async () => {
        mockApi({ ...base, permissions: ['users.view'] });
        const { w } = await mountAt('/');
        const links = w.findAll('nav a').map((a) => a.text());
        expect(links).toEqual(['Dashboard', 'Benutzer']);
    });

    it('Seite ohne Berechtigung zeigt „Kein Zugriff“', async () => {
        mockApi({ ...base, permissions: ['users.view'] });
        const { w, router } = await mountAt('/protokoll');
        expect(router.currentRoute.value.name).toBe('forbidden');
        expect(w.text()).toContain('Kein Zugriff');
    });

    it('unbekannte Adresse zeigt die 404-Seite', async () => {
        mockApi({ ...base });
        const { w } = await mountAt('/gibt-es-nicht');
        expect(w.text()).toContain('Seite nicht gefunden');
    });

    it('Kundenumschalter erscheint nur mit Berechtigung und mehreren Kunden', async () => {
        mockApi({ ...base, permissions: ['organizations.view'] }, [{ id: '1', name: 'Alpha', type: 'customer' }, { id: '2', name: 'Beta', type: 'customer' }]);
        const { w } = await mountAt('/');
        await flushPromises();
        const sw = w.find('select[aria-label="Kunde"]');
        expect(sw.exists()).toBe(true);
        expect(sw.findAll('option').map((o) => o.text())).toEqual(['Alle Kunden', 'Alpha', 'Beta']);
    });

    it('kein Kundenumschalter bei nur einem Kunden oder ohne Berechtigung', async () => {
        mockApi({ ...base, permissions: ['organizations.view'] }, [{ id: '1', name: 'Alpha', type: 'customer' }]);
        expect((await mountAt('/')).w.find('select[aria-label="Kunde"]').exists()).toBe(false);
        mockApi({ ...base, permissions: [] });
        expect((await mountAt('/')).w.find('select[aria-label="Kunde"]').exists()).toBe(false);
    });

    it('Hinweisleiste „Support-Zugriff aktiv“ nur bei aktivem Support-Zugriff', async () => {
        mockApi({ ...base });
        expect((await mountAt('/')).w.text()).not.toContain('Support-Zugriff aktiv');
        mockApi({ ...base, support_access: { until: '2026-12-31T12:00:00Z' } });
        expect((await mountAt('/')).w.text()).toContain('Support-Zugriff aktiv bis');
    });

    it('Abmelden führt zur Anmeldeseite', async () => {
        mockApi({ ...base });
        const { w, router, auth } = await mountAt('/');
        await w.findAll('button').find((b) => b.text() === 'Abmelden')!.trigger('click');
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('login'));
        expect(auth.isAuthenticated).toBe(false);
    });
});

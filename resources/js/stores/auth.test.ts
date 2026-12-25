import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useAuthStore, type SessionUser } from './auth';

const user: SessionUser = {
    id: '1', name: 'Test', email: 'a@example.test', locale: 'en', tenant: null, organization_scope: 'all',
    organization_ids: null, is_platform_admin: false, permissions: ['users.view'], mfa_enabled: false, mfa_required: false, support_access: null,
};

function respond(status: number, body: unknown) {
    return vi.fn(async () => ({ status, ok: status < 400, statusText: 'x', json: async () => body }) as Response);
}

beforeEach(() => {
    setActivePinia(createPinia());
    document.cookie = 'XSRF-TOKEN=abc';
});
afterEach(() => vi.unstubAllGlobals());

describe('Auth-Store', () => {
    it('fetchMe: 401 bedeutet nicht angemeldet, kein Fehler', async () => {
        vi.stubGlobal('fetch', respond(401, { message: 'Unauthenticated.' }));
        const s = useAuthStore();
        await s.fetchMe();
        expect(s.ready).toBe(true);
        expect(s.isAuthenticated).toBe(false);
    });

    it('fetchMe: setzt Benutzer und Berechtigungen', async () => {
        vi.stubGlobal('fetch', respond(200, { data: user }));
        const s = useAuthStore();
        await s.fetchMe();
        expect(s.can('users.view')).toBe(true);
        expect(s.can('audit.view')).toBe(false);
        expect(document.documentElement.lang).toBe('en'); // Sprache des Benutzers wird übernommen
    });

    it('fetchMe: andere Fehler werden weitergegeben, ready bleibt trotzdem gesetzt', async () => {
        vi.stubGlobal('fetch', respond(500, { message: 'boom' }));
        const s = useAuthStore();
        await expect(s.fetchMe()).rejects.toThrow('boom');
        expect(s.ready).toBe(true);
    });

    it('login: sendet CSRF-Token und Sprache, meldet ok', async () => {
        const f = respond(200, { data: user });
        vi.stubGlobal('fetch', f);
        const s = useAuthStore();
        expect(await s.login('a@example.test', 'pw')).toBe('ok');
        const [url, init] = f.mock.calls[0] as unknown as [string, RequestInit];
        expect(url).toBe('/api/v1/auth/login');
        expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('abc');
        expect((init.headers as Record<string, string>)['Accept-Language']).toBeTruthy();
        expect(s.isAuthenticated).toBe(true);
    });

    it('login: verlangt der Server einen zweiten Faktor, ist der Benutzer noch nicht angemeldet', async () => {
        vi.stubGlobal('fetch', respond(200, { mfa_required: true }));
        const s = useAuthStore();
        expect(await s.login('a@example.test', 'pw')).toBe('mfa');
        expect(s.mfaPending).toBe(true);
        expect(s.isAuthenticated).toBe(false);
    });

    it('logout: Benutzer wird auch bei Serverfehler lokal entfernt', async () => {
        const s = useAuthStore();
        s.applyUser(user);
        vi.stubGlobal('fetch', respond(500, {}));
        await expect(s.logout()).rejects.toBeDefined();
        expect(s.isAuthenticated).toBe(false);
    });
});

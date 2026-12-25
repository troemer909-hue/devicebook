import { describe, expect, it, vi } from 'vitest';
import type { RouteLocationNormalized } from 'vue-router';
import { resolveAccess, type GuardAuth } from './guard';

function route(path: string, meta: RouteLocationNormalized['meta'] = {}): RouteLocationNormalized {
    return { path, fullPath: path, meta } as RouteLocationNormalized;
}

function auth(over: Partial<GuardAuth> = {}, permissions: string[] = []): GuardAuth {
    return {
        ready: true,
        isAuthenticated: false,
        mfaPending: false,
        mfaSetup: false,
        fetchMe: vi.fn(async () => undefined),
        can: (p: string) => permissions.includes(p),
        ...over,
    };
}

describe('Routen-Wächter', () => {
    it('lädt die Sitzung einmalig, wenn sie noch nicht bekannt ist', async () => {
        const a = auth({ ready: false });
        await resolveAccess(route('/login', { public: true }), a);
        expect(a.fetchMe).toHaveBeenCalledTimes(1);
    });

    it('lässt Nicht-Angemeldete nur öffentliche Seiten sehen', async () => {
        expect(await resolveAccess(route('/login', { public: true }), auth())).toBe(true);
        expect(await resolveAccess(route('/geraete'), auth())).toEqual({ name: 'login', query: { redirect: '/geraete' } });
        expect(await resolveAccess(route('/'), auth())).toEqual({ name: 'login', query: undefined });
    });

    it('leitet Angemeldete von der Anmeldeseite zum Dashboard', async () => {
        expect(await resolveAccess(route('/login', { public: true, guestOnly: true }), auth({ isAuthenticated: true }))).toEqual({ name: 'dashboard' });
    });

    it('verweigert Seiten ohne Berechtigung', async () => {
        const a = auth({ isAuthenticated: true }, ['users.view']);
        expect(await resolveAccess(route('/benutzer', { permission: 'users.view' }), a)).toBe(true);
        expect(await resolveAccess(route('/protokoll', { permission: 'audit.view' }), a)).toEqual({ name: 'forbidden' });
    });

    it('verlangt für den zweiten Faktor eine angefangene Anmeldung', async () => {
        const meta = { public: true, requiresMfaPending: true };
        expect(await resolveAccess(route('/login/mfa', meta), auth())).toEqual({ name: 'login' });
        expect(await resolveAccess(route('/login/mfa', meta), auth({ mfaPending: true }))).toBe(true);
    });

    it('leitet je nach Art des zweiten Faktors auf die passende Seite', async () => {
        const verify = { public: true, requiresMfaPending: true };
        const setup = { public: true, requiresMfaPending: true, mfaSetupPage: true };
        expect(await resolveAccess(route('/login/mfa', verify), auth({ mfaPending: true, mfaSetup: true }))).toEqual({ name: 'login-mfa-setup' });
        expect(await resolveAccess(route('/login/mfa-einrichtung', setup), auth({ mfaPending: true, mfaSetup: false }))).toEqual({ name: 'login-mfa' });
        expect(await resolveAccess(route('/login/mfa-einrichtung', setup), auth({ mfaPending: true, mfaSetup: true }))).toBe(true);
    });
});

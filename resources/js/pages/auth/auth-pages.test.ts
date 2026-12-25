import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';
import { i18n } from '../../i18n';
import { createAppRouter } from '../../router';
import App from '../../App.vue';

function stub(handler: (url: string, init?: RequestInit) => { status: number; body: unknown }) {
    const f = vi.fn(async (url: string, init?: RequestInit) => {
        const r = handler(url, init);
        return { status: r.status, ok: r.status < 400, statusText: '', json: async () => r.body } as Response;
    });
    vi.stubGlobal('fetch', f);
    return f;
}

async function mountAt(path: string) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const router = createAppRouter(createMemoryHistory());
    router.push(path);
    await router.isReady();
    const w = mount(App, { global: { plugins: [pinia, router, i18n] } });
    await flushPromises();
    return { w, router };
}

beforeEach(() => {
    i18n.global.locale.value = 'de';
    document.cookie = 'XSRF-TOKEN=abc';
});
afterEach(() => vi.unstubAllGlobals());

describe('Anmeldeseiten', () => {
    it('Anmeldung zeigt die Serverfehlermeldung und verrät nichts weiter', async () => {
        stub((url) => (url === '/api/v1/me' ? { status: 401, body: {} } : { status: 422, body: { message: 'Anmeldung nicht erfolgreich.' } }));
        const { w } = await mountAt('/login');
        await w.find('input[type=email]').setValue('a@example.test');
        await w.find('input[type=password]').setValue('falsch');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(w.text()).toContain('Anmeldung nicht erfolgreich.');
    });

    it('erfolgreiche Anmeldung führt zur ursprünglich gewünschten Seite', async () => {
        const user = { id: '1', name: 'T', email: 'a@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false, permissions: ['users.view'], support_access: null };
        let loggedIn = false;
        stub((url) => {
            if (url === '/api/v1/me') return loggedIn ? { status: 200, body: { data: user } } : { status: 401, body: {} };
            if (url === '/api/v1/auth/login') { loggedIn = true; return { status: 200, body: { data: user } }; }
            return { status: 200, body: { data: [] } };
        });
        const { w, router } = await mountAt('/benutzer');
        expect(router.currentRoute.value.query.redirect).toBe('/benutzer');
        await w.find('input[type=email]').setValue('a@example.test');
        await w.find('input[type=password]').setValue('pw');
        await w.find('form').trigger('submit');
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('users'));
    });

    it('verlangt der Server einen zweiten Faktor, folgt die Code-Eingabe', async () => {
        stub((url) => (url === '/api/v1/me' ? { status: 401, body: {} } : { status: 200, body: { mfa_required: true } }));
        const { w, router } = await mountAt('/login');
        await w.find('input[type=email]').setValue('a@example.test');
        await w.find('input[type=password]').setValue('pw');
        await w.find('form').trigger('submit');
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('login-mfa'));
        await flushPromises();
        expect(w.text()).toContain('Zweiter Faktor');
    });

    it('Code-Seite ist ohne angefangene Anmeldung nicht erreichbar', async () => {
        stub(() => ({ status: 401, body: {} }));
        const { router } = await mountAt('/login/mfa');
        expect(router.currentRoute.value.name).toBe('login');
    });

    it('„Passwort vergessen“ zeigt immer dieselbe Bestätigung', async () => {
        const f = stub((url) => (url === '/api/v1/me' ? { status: 401, body: {} } : { status: 202, body: {} }));
        const { w } = await mountAt('/passwort-vergessen');
        await w.find('input[type=email]').setValue('x@example.test');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(w.text()).toContain('Wenn ein Konto zu dieser Adresse existiert');
        expect(f.mock.calls.some((c) => c[0] === '/api/v1/auth/password/forgot')).toBe(true);
    });

    it('Einladung: Link aus der E-Mail setzt das Passwort', async () => {
        const f = stub((url) => (url === '/api/v1/me' ? { status: 401, body: {} } : { status: 200, body: { message: 'ok' } }));
        const { w, router } = await mountAt('/reset-password?invitation=1&token=tok&email=n%40example.test');
        expect(w.text()).toContain('Einladung annehmen');
        const [pw, repeat] = w.findAll('input[type=password]');
        await pw.setValue('Ein-gutes-Passwort-2026');
        await repeat.setValue('Ein-gutes-Passwort-2027');
        expect(w.text()).toContain('Die Passwörter stimmen nicht überein.');
        await repeat.setValue('Ein-gutes-Passwort-2026');
        await w.find('form').trigger('submit');
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('login'));
        const call = f.mock.calls.find((c) => c[0] === '/api/v1/auth/password/reset')!;
        expect(JSON.parse(String((call[1] as RequestInit).body))).toMatchObject({ email: 'n@example.test', token: 'tok', password_confirmation: 'Ein-gutes-Passwort-2026' });
    });

    it('unvollständiger Link wird erklärt', async () => {
        stub(() => ({ status: 401, body: {} }));
        const { w } = await mountAt('/reset-password');
        expect(w.text()).toContain('Dieser Link ist unvollständig');
        expect(w.find('form').exists()).toBe(false);
    });

    it('Pflicht zum zweiten Faktor: Einrichtung mit QR-Code, Bestätigung und einmalige Anzeige der Wiederherstellungscodes', async () => {
        const user = { id: '1', name: 'T', email: 'a@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false, mfa_enabled: true, mfa_required: true, permissions: [], support_access: null };
        const f = stub((url) => {
            if (url === '/api/v1/me') return { status: 401, body: {} };
            if (url === '/api/v1/auth/login') return { status: 200, body: { mfa_setup_required: true } };
            if (url === '/api/v1/auth/mfa/setup') return { status: 200, body: { secret: 'ABCDEF', otpauth_uri: 'otpauth://totp/x', qr_svg: '<svg data-qr="1"></svg>' } };
            if (url === '/api/v1/auth/mfa/confirm') return { status: 200, body: { recovery_codes: ['aaaaa-bbbbb', 'ccccc-ddddd'], user } };
            return { status: 200, body: {} };
        });
        const { w, router } = await mountAt('/login');
        await w.find('input[type=email]').setValue('a@example.test');
        await w.find('input[type=password]').setValue('pw');
        await w.find('form').trigger('submit');
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('login-mfa-setup'));
        await vi.waitFor(() => expect(w.find('[data-test=qr] svg').exists()).toBe(true));
        expect(w.find('[data-test=secret]').text()).toBe('ABCDEF');
        await w.find('input').setValue('123 456');
        await w.find('form').trigger('submit');
        await vi.waitFor(() => expect(w.find('[data-test=recovery-codes]').exists()).toBe(true));
        expect(w.findAll('[data-test=recovery-codes] li').map((l) => l.text())).toEqual(['aaaaa-bbbbb', 'ccccc-ddddd']);
        const confirm = f.mock.calls.find((c) => c[0] === '/api/v1/auth/mfa/confirm')!;
        expect(JSON.parse(String((confirm[1] as RequestInit).body))).toEqual({ code: '123456' });
        await w.findAll('button').find((b) => b.text().includes('gesichert'))!.trigger('click');
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('dashboard'));
    });
});

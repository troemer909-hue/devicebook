import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import { useThemeStore } from '../../stores/theme';
import ProfilePage from './ProfilePage.vue';

const me = (over: Partial<SessionUser> = {}): SessionUser => ({
    id: 'me', name: 'Erika Muster', email: 'erika@example.test', locale: 'de', tenant: { id: 't', name: 'T' }, organization_scope: 'all', organization_ids: null,
    is_platform_admin: false, mfa_enabled: false, mfa_required: false, permissions: [], support_access: null, ...over,
});

type Call = { method: string; url: string; body?: unknown };

function stub(handlers: Record<string, (body: unknown) => { status: number; body: unknown }> = {}) {
    const calls: Call[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        const body = init?.body ? JSON.parse(String(init.body)) : undefined;
        calls.push({ method, url, body });
        const h = handlers[`${method} ${url}`];
        const r = h ? h(body) : { status: 200, body: {} };
        return { status: r.status, ok: r.status < 400, statusText: 'x', json: async () => r.body } as Response;
    }));
    return calls;
}

async function mountPage(user: SessionUser) {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = user;
    const w = mount(ProfilePage, { global: { plugins: [pinia, i18n] } });
    await flushPromises();
    return w;
}

beforeEach(() => { i18n.global.locale.value = 'de'; localStorage.clear(); });
afterEach(() => vi.unstubAllGlobals());

describe('Profil', () => {
    it('speichert die Sprache am Benutzer und wendet sie sofort an', async () => {
        const calls = stub({ 'PATCH /api/v1/profile': () => ({ status: 200, body: { data: me({ locale: 'tr' }) } }) });
        const w = await mountPage(me());
        const select = w.find('[data-test=language] select');
        await select.setValue('tr');
        await flushPromises();
        expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({ locale: 'tr' });
        expect(i18n.global.locale.value).toBe('tr');
        expect(useAuthStore().user!.locale).toBe('tr');
    });

    it('wählt die Darstellung hell, dunkel oder wie das Gerät und merkt sie sich', async () => {
        stub();
        const w = await mountPage(me());
        const theme = useThemeStore();
        await w.find('[data-test=theme] select').setValue('dark');
        expect(theme.preference).toBe('dark');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(localStorage.getItem('db-theme')).toBe('dark');
        await w.find('[data-test=theme] select').setValue('light');
        expect(document.documentElement.classList.contains('dark')).toBe(false);
    });

    it('richtet den zweiten Faktor ein und zeigt die Wiederherstellungscodes', async () => {
        const calls = stub({
            'POST /api/v1/auth/mfa/setup': () => ({ status: 200, body: { secret: 'ABC123', otpauth_uri: 'otpauth://x', qr_svg: '<svg data-qr="1"></svg>' } }),
            'POST /api/v1/auth/mfa/confirm': () => ({ status: 200, body: { recovery_codes: ['AAAA-1111', 'BBBB-2222'] } }),
            'GET /api/v1/me': () => ({ status: 200, body: { data: me({ mfa_enabled: true }) } }),
        });
        const w = await mountPage(me());
        expect(w.find('[data-test=mfa-state]').text()).toContain('nicht eingerichtet');
        await w.find('[data-test=setup]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=qr] svg').exists()).toBe(true);
        expect(w.text()).toContain('ABC123');
        await w.find('input').setValue('123 456');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(calls.find((c) => c.url === '/api/v1/auth/mfa/confirm')!.body).toEqual({ code: '123456' });
        expect(w.find('[data-test=recovery-codes]').text()).toContain('AAAA-1111');
        expect(w.find('[data-test=mfa-state]').text()).toContain('aktiv');
    });

    it('erneuert die Wiederherstellungscodes mit Passwort und zeigt ein falsches Passwort an', async () => {
        let attempt = 0;
        stub({ 'POST /api/v1/auth/mfa/recovery-codes': () => (++attempt === 1 ? { status: 422, body: {} } : { status: 200, body: { recovery_codes: ['NEW-0001'] } }) });
        const w = await mountPage(me({ mfa_enabled: true }));
        expect(w.find('[data-test=renew]').attributes('disabled')).toBeDefined();
        await w.find('input[type=password]').setValue('falsch');
        await w.find('[data-test=renew]').trigger('click');
        await flushPromises();
        expect(w.text()).toContain('Das Passwort stimmt nicht');
        await w.find('input[type=password]').setValue('richtig');
        await w.find('[data-test=renew]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=recovery-codes]').text()).toContain('NEW-0001');
    });

    it('schaltet den zweiten Faktor aus, außer die Rolle verlangt ihn', async () => {
        const calls = stub({ 'GET /api/v1/me': () => ({ status: 200, body: { data: me({ mfa_enabled: false }) } }) });
        const w = await mountPage(me({ mfa_enabled: true }));
        await w.find('input[type=password]').setValue('geheim');
        await w.find('[data-test=disable]').trigger('click');
        await flushPromises();
        expect(calls.find((c) => c.method === 'DELETE')!.body).toEqual({ password: 'geheim' });
        expect(w.find('[data-test=mfa-state]').text()).toContain('nicht eingerichtet');

        const required = await mountPage(me({ mfa_enabled: true, mfa_required: true }));
        expect(required.find('[data-test=disable]').exists()).toBe(false);
        expect(required.text()).toContain('Ihre Rolle verlangt den zweiten Faktor');
    });
});

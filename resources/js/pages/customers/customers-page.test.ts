import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import CustomersPage from './CustomersPage.vue';

const me = (permissions: string[], mode: 'service' | 'own_operation' = 'service'): SessionUser => ({
    id: 'me', name: 'Ich', email: 'ich@example.test', locale: 'de', tenant: { id: 't', name: 'T', operating_mode: mode }, organization_scope: 'all', organization_ids: null,
    is_platform_admin: false, mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const customer = (id: string, name: string) => ({ id, name, type: 'customer', default_locale: null, effective_locale: 'de' });

type Call = { method: string; url: string; body?: unknown };

function stub(customers: unknown[], failures: Record<string, { status: number; body: unknown }> = {}) {
    const calls: Call[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const failure = failures[`${method} ${url}`];
        if (failure) return { status: failure.status, ok: false, statusText: 'x', json: async () => failure.body } as Response;
        if (url === '/api/v1/organizations' && method === 'GET') return { status: 200, ok: true, json: async () => ({ data: customers }) } as Response;
        if (url.endsWith('/responsibles')) return { status: 200, ok: true, json: async () => ({ data: [{ id: 'u1', name: 'Karla Kunde', email: 'karla@example.test', status: 'active', scope: 'assigned', roles: ['customer_admin'] }] }) } as Response;
        if (method === 'DELETE') return { status: 204, ok: true, json: async () => ({}) } as Response;
        return { status: 200, ok: true, json: async () => ({ data: {} }) } as Response;
    }));
    return calls;
}

const ALL = ['organizations.view', 'organizations.manage', 'users.view', 'users.manage'];

async function mountPage(permissions = ALL, mode: 'service' | 'own_operation' = 'service') {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions, mode);
    const w = mount(CustomersPage, { global: { plugins: [pinia, i18n] }, attachTo: document.body });
    await flushPromises();
    return w;
}
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const set = (el: HTMLInputElement, v: string) => { el.value = v; el.dispatchEvent(new Event('input')); };

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Kundenverwaltung', () => {
    it('listet Kunden und zeigt den Leerzustand', async () => {
        stub([customer('o1', 'Praxis Nord'), customer('o2', 'Praxis Süd')]);
        const w = await mountPage();
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(w.text()).toContain('Praxis Süd');
        w.unmount();
        stub([]);
        const empty = await mountPage();
        expect(empty.text()).toContain('Noch keine Kunden');
        expect(empty.text()).toContain('Legen Sie Ihren ersten Kunden an');
        empty.unmount();
        const readOnly = await mountPage(['organizations.view']);
        expect(readOnly.text()).toContain('noch kein Kunde zugeordnet');
        expect(readOnly.find('[data-test=create]').exists()).toBe(false);
    });

    it('legt einen Kunden an und lädt die Liste und den Umschalter neu', async () => {
        const calls = stub([]);
        const w = await mountPage();
        await w.find('[data-test=create]').trigger('click');
        set(document.body.querySelector('input')!, 'Neue Praxis');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toEqual({ name: 'Neue Praxis', default_locale: null });
        expect(calls.filter((c) => c.method === 'GET' && c.url === '/api/v1/organizations').length).toBeGreaterThanOrEqual(3);
        w.unmount();
    });

    it('zeigt Prüffehler am Feld', async () => {
        stub([], { 'POST /api/v1/organizations': { status: 422, body: { message: 'x', errors: { name: ['Der Name ist erforderlich.'] } } } });
        const w = await mountPage();
        await w.find('[data-test=create]').trigger('click');
        set(document.body.querySelector('input')!, 'x');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save]'));
        expect(document.body.textContent).toContain('Der Name ist erforderlich.');
        w.unmount();
    });

    it('bearbeitet einen Kunden mit Sprache', async () => {
        const calls = stub([customer('o1', 'Praxis Nord')]);
        const w = await mountPage();
        await w.find('[data-test=edit]').trigger('click');
        const select = document.body.querySelector('select')!;
        select.value = 'ru'; select.dispatchEvent(new Event('change'));
        await flushPromises();
        await click(document.body.querySelector('[data-test=save]'));
        expect(calls.find((c) => c.method === 'PATCH')).toMatchObject({ url: '/api/v1/organizations/o1', body: { name: 'Praxis Nord', default_locale: 'ru' } });
        w.unmount();
    });

    it('zeigt Zuständige und lädt den Kundenadministrator ein', async () => {
        const calls = stub([customer('o1', 'Praxis Nord')]);
        const w = await mountPage();
        await w.find('[data-test=detail]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-test=responsibles]')!.textContent).toContain('Karla Kunde');
        const inputs = document.body.querySelectorAll<HTMLInputElement>('input');
        set(inputs[0], 'Neuer Admin'); set(inputs[1], 'admin@example.test');
        await flushPromises();
        await click(document.body.querySelector('[data-test=invite-admin]'));
        expect(calls.find((c) => c.method === 'POST')).toMatchObject({ url: '/api/v1/organizations/o1/admins', body: { name: 'Neuer Admin', email: 'admin@example.test', locale: 'de' } });
        w.unmount();
    });

    it('löscht erst nach Bestätigung', async () => {
        const calls = stub([customer('o1', 'Praxis Nord')]);
        const w = await mountPage();
        await w.find('[data-test=detail]').trigger('click');
        await flushPromises();
        await click(document.body.querySelector('[data-test=delete]'));
        expect(document.body.textContent).toContain('„Praxis Nord“ wird gelöscht');
        expect(calls.some((c) => c.method === 'DELETE')).toBe(false);
        await click(document.body.querySelector('[data-test=confirm-delete]'));
        expect(calls.find((c) => c.method === 'DELETE')!.url).toBe('/api/v1/organizations/o1');
        w.unmount();
    });

    it('im Eigenbetrieb kann man keinen Kunden anlegen oder löschen', async () => {
        stub([customer('o1', 'Eigener Betrieb')]);
        const w = await mountPage(ALL, 'own_operation');
        expect(w.find('[data-test=create]').exists()).toBe(false);
        await w.find('[data-test=detail]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-test=delete]')).toBeNull();
        w.unmount();
    });

    it('zeigt einen Ladefehler mit erneutem Versuch', async () => {
        stub([], { 'GET /api/v1/organizations': { status: 500, body: {} } });
        const w = await mountPage();
        expect(w.find('[role=alert]').text()).toContain('konnten nicht geladen werden');
        w.unmount();
    });
});

import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import { useOrganizationStore } from '../../stores/organizations';
import { useToastStore } from '../../stores/toast';
import UsersPage from './UsersPage.vue';

const me = (permissions: string[], scope: 'all' | 'assigned' = 'all'): SessionUser => ({
    id: 'me', name: 'Ich', email: 'ich@example.test', locale: 'de', tenant: { id: 't', name: 'T' }, organization_scope: scope, organization_ids: null,
    is_platform_admin: false, mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const user = (id: string, over: Record<string, unknown> = {}) => ({
    id, name: `Name ${id}`, email: `${id}@example.test`, locale: 'de', status: 'active', locked: false, last_login_at: null,
    organization_scope: 'assigned', organization_ids: ['o1'], roles: [{ id: 'r1', key: 'employee', name: 'Mitarbeiter' }], mfa_enabled: false, ...over,
});
const roles = [
    { id: 'r1', key: 'employee', name: 'Mitarbeiter', assignable: true },
    { id: 'r2', key: 'tenant_admin', name: 'Mandantenadministrator', assignable: false },
];

type Call = { method: string; url: string; body?: unknown };

function stub(users: unknown[], failures: Record<string, { status: number; body: unknown }> = {}) {
    const calls: Call[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const failure = failures[`${method} ${url}`];
        if (failure) return { status: failure.status, ok: false, statusText: 'x', json: async () => failure.body } as Response;
        if (url === '/api/v1/users' && method === 'GET') return { status: 200, ok: true, json: async () => ({ data: users }) } as Response;
        if (url === '/api/v1/users/roles') return { status: 200, ok: true, json: async () => ({ data: roles }) } as Response;
        if (url === '/api/v1/organizations') return { status: 200, ok: true, json: async () => ({ data: [{ id: 'o1', name: 'Praxis Nord', type: 'customer' }, { id: 'o2', name: 'Praxis Süd', type: 'customer' }] }) } as Response;
        return { status: 200, ok: true, json: async () => ({ data: {} }) } as Response;
    }));
    return calls;
}

async function mountPage(permissions = ['users.view', 'users.manage'], scope: 'all' | 'assigned' = 'all') {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions, scope);
    const w = mount(UsersPage, { global: { plugins: [pinia, i18n] }, attachTo: document.body });
    await flushPromises();
    return w;
}
const body = () => document.body;
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Benutzerverwaltung', () => {
    it('zeigt Benutzer mit Rolle, Status und Kunden', async () => {
        stub([user('a'), user('b', { status: 'invited', organization_scope: 'all', organization_ids: null }), user('c', { status: 'disabled' })]);
        const w = await mountPage();
        const text = w.text();
        expect(w.findAll('tbody tr')).toHaveLength(3);
        expect(text).toContain('Mitarbeiter');
        expect(text).toContain('Praxis Nord');
        expect(text).toContain('Alle Kunden');
        expect(text).toContain('Eingeladen');
        expect(text).toContain('Gesperrt');
    });

    it('zeigt den Leerzustand und bei Fehlern eine Meldung mit erneutem Versuch', async () => {
        stub([]);
        expect((await mountPage()).text()).toContain('Keine Benutzer');
        vi.unstubAllGlobals();
        stub([], { 'GET /api/v1/users': { status: 500, body: {} } });
        const w = await mountPage();
        expect(w.find('[role=alert]').text()).toContain('konnten nicht geladen werden');
        expect(w.text()).toContain('Erneut versuchen');
    });

    it('ohne users.manage gibt es keine Aktionen und keine Rollenabfrage', async () => {
        const calls = stub([user('a')]);
        const w = await mountPage(['users.view']);
        expect(w.find('[data-test=invite]').exists()).toBe(false);
        expect(w.find('[data-test=block]').exists()).toBe(false);
        expect(calls.some((c) => c.url === '/api/v1/users/roles')).toBe(false);
    });

    it('lädt mit Rolle und Zuständigkeit ein und bietet nur vergebbare Rollen an', async () => {
        const calls = stub([]);
        const w = await mountPage();
        await w.find('[data-test=invite]').trigger('click');
        const options = [...body().querySelectorAll('select')].flatMap((s) => [...s.options].map((o) => o.textContent));
        expect(options).toContain('Mitarbeiter');
        expect(options).not.toContain('Mandantenadministrator');

        const inputs = body().querySelectorAll<HTMLInputElement>('input:not([type=checkbox])');
        inputs[0].value = 'Erika Muster'; inputs[0].dispatchEvent(new Event('input'));
        inputs[1].value = 'erika@example.test'; inputs[1].dispatchEvent(new Event('input'));
        const scope = [...body().querySelectorAll('select')].find((s) => [...s.options].some((o) => o.value === 'assigned'))!;
        scope.value = 'assigned'; scope.dispatchEvent(new Event('change'));
        await flushPromises();
        await click([...body().querySelectorAll('input[type=checkbox]')].at(0)!);
        await click(body().querySelector('[data-test=send-invite]'));

        const post = calls.find((c) => c.method === 'POST' && c.url === '/api/v1/users')!;
        expect(post.body).toMatchObject({ name: 'Erika Muster', email: 'erika@example.test', role: 'employee', scope: 'assigned', organization_ids: ['o1'] });
        expect(calls.filter((c) => c.url === '/api/v1/users' && c.method === 'GET')).toHaveLength(2); // Liste neu geladen
        w.unmount();
    });

    it('zeigt Prüffehler des Servers am Feld und lässt den Dialog offen', async () => {
        stub([], { 'POST /api/v1/users': { status: 422, body: { message: 'x', errors: { email: ['Diese E-Mail-Adresse ist bereits vergeben.'] } } } });
        const w = await mountPage();
        await w.find('[data-test=invite]').trigger('click');
        await click(body().querySelector('[data-test=send-invite]'));
        expect(body().textContent).toContain('bereits vergeben');
        expect(body().querySelector('[data-test=send-invite]')).not.toBeNull();
        w.unmount();
    });

    it('sperrt und entsperrt, aber nicht das eigene Konto', async () => {
        const calls = stub([user('me'), user('a'), user('c', { status: 'disabled' })]);
        const w = await mountPage();
        const buttons = w.findAll('[data-test=block]');
        expect(buttons).toHaveLength(2); // nicht für „me“
        await buttons[0].trigger('click');
        await flushPromises();
        await w.findAll('[data-test=block]')[1].trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.method === 'POST' && c.url === '/api/v1/users/a/disable')).toBe(true);
        expect(calls.some((c) => c.method === 'POST' && c.url === '/api/v1/users/c/enable')).toBe(true);
    });

    it('ändert die Rolle und zeigt eine Serverablehnung als Hinweis', async () => {
        const calls = stub([user('a')], { 'PUT /api/v1/users/a/role': { status: 403, body: { message: 'Es können nur Berechtigungen vergeben werden, die Sie selbst besitzen.' } } });
        const w = await mountPage();
        await w.find('[data-test=role]').trigger('click');
        await click(body().querySelector('[data-test=save-role]'));
        expect(calls.find((c) => c.method === 'PUT')!.body).toEqual({ role: 'employee' });
        expect(useToastStore().items.map((i) => i.message).join()).toContain('nur Berechtigungen vergeben');
        expect(useToastStore().items.at(-1)!.tone).toBe('error');
        w.unmount();
    });

    it('Zuständigkeit: ohne Zugriff auf alle Kunden gibt es die Auswahl „Alle Kunden“ nicht', async () => {
        const calls = stub([user('a')]);
        const w = await mountPage(['users.view', 'users.manage'], 'assigned');
        await w.find('[data-test=resp]').trigger('click');
        const select = body().querySelector('select')!;
        expect([...select.options].map((o) => o.value)).toEqual(['assigned']);
        await click(body().querySelector('[data-test=save-resp]'));
        expect(calls.find((c) => c.method === 'PUT' && c.url === '/api/v1/users/a/organizations')!.body).toEqual({ scope: 'assigned', organization_ids: ['o1'] });
        w.unmount();
    });

    it('verwendet den geladenen Kundenspeicher nur einmal', async () => {
        const calls = stub([user('a')]);
        await mountPage();
        expect(useOrganizationStore().items).toHaveLength(2);
        expect(calls.filter((c) => c.url === '/api/v1/organizations')).toHaveLength(1);
    });
});

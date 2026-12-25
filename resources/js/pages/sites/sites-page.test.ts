import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import { useOrganizationStore } from '../../stores/organizations';
import { useToastStore } from '../../stores/toast';
import SitesPage from './SitesPage.vue';

const site = (id: string, over: Record<string, unknown> = {}) => ({ id, organization_id: 'o1', name: `Standort ${id}`, code: null, street: null, postal_code: null, city: 'Leipzig', country: 'DE', timezone: 'Europe/Berlin', holiday_calendar: null, content_language: 'de', responsibles: [], ...over });
const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const ADMIN = ['sites.view', 'sites.manage', 'sites.view_all', 'organizations.view'];

function stub(sites: unknown[], fail: Record<string, { status: number; body: unknown }> = {}) {
    const calls: { method: string; url: string; body?: unknown }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const f = fail[`${method} ${url}`];
        if (f) return { status: f.status, ok: false, statusText: 'x', json: async () => f.body } as Response;
        const ok = (data: unknown) => ({ status: 200, ok: true, json: async () => ({ data }) }) as Response;
        if (url === '/api/v1/sites' && method === 'GET') return ok(sites);
        if (url === '/api/v1/organizations') return ok([{ id: 'o1', name: 'Praxis Nord', type: 'customer' }, { id: 'o2', name: 'Klinik Süd', type: 'customer' }]);
        if (url.endsWith('/rooms') && method === 'GET') return ok([{ id: 'r1', name: 'Röntgenraum' }]);
        if (url.endsWith('/departments') && method === 'GET') return ok([]);
        if (url.endsWith('/responsibles') && method === 'GET') return ok([{ id: 'p1', name: 'Paul', email: 'p@example.test' }, { id: 'p2', name: 'Petra', email: 'pe@example.test' }]);
        if (url.endsWith('/rooms') && method === 'POST') return ok({ id: 'r2', name: 'Neuer Raum' });
        if (url.endsWith('/responsibles') && method === 'PUT') return ok({ ...site('s1'), responsibles: [{ id: 'p2', name: 'Petra' }] });
        return ok({});
    }));
    return calls;
}
async function mountPage(permissions = ADMIN) {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions);
    useOrganizationStore().select(null);
    const w = mount(SitesPage, { global: { plugins: [pinia, i18n] }, attachTo: document.body });
    await flushPromises();
    return w;
}
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const set = (el: HTMLInputElement, v: string) => { el.value = v; el.dispatchEvent(new Event('input')); };

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Standorte', () => {
    it('listet Standorte mit Kunde und filtert nach dem Kundenumschalter', async () => {
        stub([site('s1'), site('s2', { organization_id: 'o2', city: null })]);
        const w = await mountPage();
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(w.text()).toContain('Praxis Nord');
        expect(w.text()).toContain('Klinik Süd');
        useOrganizationStore().select('o2');
        await flushPromises();
        expect(w.findAll('tbody tr')).toHaveLength(1);
        expect(w.text()).toContain('Standort s2');
    });

    it('zeigt Leerzustand und Ladefehler', async () => {
        stub([]);
        expect((await mountPage()).text()).toContain('Keine Standorte');
        vi.unstubAllGlobals();
        stub([], { 'GET /api/v1/sites': { status: 500, body: {} } });
        expect((await mountPage()).text()).toContain('konnten nicht geladen werden');
    });

    it('legt einen Standort an und zeigt Prüffehler des Servers', async () => {
        const calls = stub([], { 'POST /api/v1/sites': { status: 422, body: { errors: { timezone: ['Ungültige Zeitzone.'] } } } });
        const w = await mountPage();
        await w.find('[data-test=create]').trigger('click');
        const inputs = document.body.querySelectorAll<HTMLInputElement>('input');
        set(inputs[0], 'Praxis Mitte');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toMatchObject({ organization_id: 'o1', name: 'Praxis Mitte', timezone: 'Europe/Berlin', content_language: 'de', code: null });
        expect(document.body.textContent).toContain('Ungültige Zeitzone.');
        w.unmount();
    });

    it('bearbeitet einen Standort ohne den Kunden zu senden', async () => {
        const calls = stub([site('s1')]);
        const w = await mountPage();
        await w.find('[data-test=edit]').trigger('click');
        await click(document.body.querySelector('[data-test=save]'));
        const patch = calls.find((c) => c.method === 'PATCH')!;
        expect(patch.url).toBe('/api/v1/sites/s1');
        expect(patch.body).not.toHaveProperty('organization_id');
        w.unmount();
    });

    it('verwaltet Räume und speichert Verantwortliche', async () => {
        const calls = stub([site('s1', { responsibles: [{ id: 'p1', name: 'Paul' }] })]);
        const w = await mountPage();
        await w.find('[data-test=detail]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-test=rooms]')!.textContent).toContain('Röntgenraum');
        const boxes = document.body.querySelectorAll<HTMLInputElement>('[data-test=people] input[type=checkbox]');
        expect([boxes[0].checked, boxes[1].checked]).toEqual([true, false]);

        const room = document.body.querySelector<HTMLInputElement>('[data-test=room-name] input')!;
        set(room, 'Neuer Raum');
        await flushPromises();
        await click(document.body.querySelector('[data-test=add-room]'));
        expect(calls.find((c) => c.method === 'POST' && c.url.endsWith('/rooms'))!.body).toEqual({ name: 'Neuer Raum' });
        expect(document.body.querySelector('[data-test=rooms]')!.textContent).toContain('Neuer Raum');

        boxes[0].click(); boxes[1].click();
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-responsibles]'));
        expect(calls.find((c) => c.method === 'PUT')!.body).toEqual({ user_ids: ['p2'] });
        expect(useToastStore().items.at(-1)).toMatchObject({ tone: 'ok' });

        await click(document.body.querySelector('[data-test=remove-room]'));
        expect(calls.some((c) => c.method === 'DELETE' && c.url === '/api/v1/rooms/r1')).toBe(true);
        w.unmount();
    });

    it('löscht erst nach Bestätigung', async () => {
        const calls = stub([site('s1')]);
        const w = await mountPage();
        await w.find('[data-test=detail]').trigger('click');
        await flushPromises();
        await click(document.body.querySelector('[data-test=delete]'));
        expect(calls.some((c) => c.method === 'DELETE')).toBe(false);
        await click(document.body.querySelector('[data-test=confirm-delete]'));
        expect(calls.find((c) => c.method === 'DELETE')!.url).toBe('/api/v1/sites/s1');
        w.unmount();
    });

    it('zeigt dem Standortleiter nur die Ansicht (kein Anlegen, Löschen, Zuweisen)', async () => {
        stub([site('s1', { responsibles: [{ id: 'p1', name: 'Paul' }] })]);
        const w = await mountPage(['sites.view', 'sites.manage']);
        expect(w.find('[data-test=create]').exists()).toBe(false);
        await w.find('[data-test=detail]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-test=delete]')).toBeNull();
        expect(document.body.querySelector('[data-test=save-responsibles]')).toBeNull();
        expect(document.body.querySelector('[data-test=responsible-names]')!.textContent).toBe('Paul');
        w.unmount();
    });

    it('ohne Änderungsrecht gibt es nur Details', async () => {
        stub([site('s1')]);
        const w = await mountPage(['sites.view', 'sites.view_all']);
        expect(w.find('[data-test=edit]').exists()).toBe(false);
        await w.find('[data-test=detail]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-test=add-room]')).toBeNull();
        w.unmount();
    });
});

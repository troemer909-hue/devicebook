import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import TenantsPage from './TenantsPage.vue';

const tenant = (id: string, over: Record<string, unknown> = {}) => ({ id, name: `Mandant ${id}`, slug: `m-${id}`, status: 'active', operating_mode: 'service', license: { plan: 'voll', valid: true, expires_at: null }, ...over });
const me: SessionUser = {
    id: 'p', name: 'Paula', email: 'p@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: true,
    mfa_enabled: false, mfa_required: false, permissions: ['platform.manage_tenants', 'platform.request_support'], support_access: null,
};

function stub(tenants: unknown[], grants: unknown[] = [], fail: Record<string, { status: number; body: unknown }> = {}) {
    const calls: { method: string; url: string; body?: unknown }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const f = fail[`${method} ${url}`];
        if (f) return { status: f.status, ok: false, statusText: 'x', json: async () => f.body } as Response;
        if (url === '/api/v1/platform/tenants' && method === 'GET') return { status: 200, ok: true, json: async () => ({ data: tenants }) } as Response;
        if (url.endsWith('/support-access') && method === 'GET') return { status: 200, ok: true, json: async () => ({ data: grants }) } as Response;
        if (url === '/api/v1/me') return { status: 200, ok: true, json: async () => ({ data: { ...me, support_access: { until: '2026-12-31T12:00:00Z', tenant: { id: 'a', name: 'X' } } } }) } as Response;
        return { status: 200, ok: true, json: async () => ({ data: {} }) } as Response;
    }));
    return calls;
}
async function mountPage() {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me;
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', name: 'dashboard', component: { template: '<i/>' } }] });
    const w = mount(TenantsPage, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return { w, router };
}
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const set = (el: HTMLInputElement, v: string) => { el.value = v; el.dispatchEvent(new Event('input')); };

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Mandantenverwaltung (Plattform)', () => {
    it('listet Mandanten mit Status und Lizenz', async () => {
        stub([tenant('a'), tenant('b', { status: 'suspended', license: null })]);
        const { w } = await mountPage();
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(w.text()).toContain('voll (gültig)');
        expect(w.text()).toContain('Gesperrt');
        expect(w.text()).toContain('Keine');
    });

    it('legt einen Mandanten an und zeigt Prüffehler', async () => {
        const calls = stub([], [], { 'POST /api/v1/platform/tenants': { status: 422, body: { errors: { admin_email: ['Diese E-Mail-Adresse ist bereits vergeben.'] } } } });
        const { w } = await mountPage();
        await w.find('[data-test=create]').trigger('click');
        const inputs = document.body.querySelectorAll<HTMLInputElement>('input');
        set(inputs[0], 'Muster Service'); set(inputs[1], 'Erika'); set(inputs[2], 'erika@example.test');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-create]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toMatchObject({ name: 'Muster Service', admin_name: 'Erika', admin_email: 'erika@example.test', plan: null, operating_mode: 'service' });
        expect(document.body.textContent).toContain('bereits vergeben');
        w.unmount();
    });

    it('sperrt und entsperrt', async () => {
        const calls = stub([tenant('a'), tenant('b', { status: 'suspended' })]);
        const { w } = await mountPage();
        for (const b of w.findAll('[data-test=status]')) await b.trigger('click');
        await flushPromises();
        expect(calls.filter((c) => c.method === 'POST').map((c) => c.url)).toEqual(['/api/v1/platform/tenants/a/suspend', '/api/v1/platform/tenants/b/activate']);
    });

    it('weist die Lizenz zu (leeres Datum = unbefristet)', async () => {
        const calls = stub([tenant('a')]);
        const { w } = await mountPage();
        await w.find('[data-test=license]').trigger('click');
        await click(document.body.querySelector('[data-test=save-license]'));
        expect(calls.find((c) => c.method === 'PUT')).toMatchObject({ url: '/api/v1/platform/tenants/a/license', body: { plan: 'voll', expires_at: null } });
        w.unmount();
    });

    it('fragt Support an und betritt nur eine gültige Freigabe', async () => {
        const future = new Date(Date.now() + 3_600_000).toISOString();
        const calls = stub([tenant('a')], [
            { id: 'g1', status: 'approved', reason: 'Fehlersuche', expires_at: future },
            { id: 'g2', status: 'requested', reason: 'Offen', expires_at: null },
            { id: 'g3', status: 'approved', reason: 'Alt', expires_at: '2020-01-01T00:00:00Z' },
        ]);
        const { w, router } = await mountPage();
        await w.find('[data-test=support]').trigger('click');
        await flushPromises();
        expect(document.body.querySelectorAll('[data-test=enter]')).toHaveLength(1);

        const reason = document.body.querySelector<HTMLInputElement>('input')!;
        set(reason, 'Fehler bei Gerätesuche');
        await flushPromises();
        await click(document.body.querySelector('[data-test=send-request]'));
        expect(calls.find((c) => c.method === 'POST' && c.url.endsWith('/support-access'))!.body).toEqual({ reason: 'Fehler bei Gerätesuche', ticket: null, duration_minutes: 60 });

        await click(document.body.querySelector('[data-test=enter]'));
        expect(calls.find((c) => c.url === '/api/v1/platform/support-access/enter')!.body).toEqual({ tenant_id: 'a', grant_id: 'g1' });
        expect(useAuthStore().user!.support_access).not.toBeNull();
        expect(router.currentRoute.value.name).toBe('dashboard');
        w.unmount();
    });
});

import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import { useToastStore } from '../../stores/toast';
import SupportAccessPage from './SupportAccessPage.vue';

const grant = (id: string, status: string, over: Record<string, unknown> = {}) => ({ id, status, requested_by: 'Paula Plattform', reason: `Grund ${id}`, ticket: 'T-1', duration_minutes: 60, expires_at: null, ...over });

function stub(grants: unknown[], failure?: { url: string; status: number; body: unknown }) {
    const calls: { method: string; url: string; body?: unknown }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        if (failure && url === failure.url) return { status: failure.status, ok: false, statusText: 'x', json: async () => failure.body } as Response;
        if (url === '/api/v1/support-access' && method === 'GET') return { status: 200, ok: true, json: async () => ({ data: grants }) } as Response;
        return { status: 200, ok: true, json: async () => ({ data: {} }) } as Response;
    }));
    return calls;
}
async function mountPage() {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    const w = mount(SupportAccessPage, { global: { plugins: [pinia, i18n] }, attachTo: document.body });
    await flushPromises();
    return w;
}
beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Support-Zugriff (Mandant)', () => {
    it('zeigt Anfragen mit Status und passenden Aktionen', async () => {
        stub([grant('a', 'requested'), grant('b', 'approved', { expires_at: '2026-12-31T12:00:00Z' }), grant('c', 'expired')]);
        const w = await mountPage();
        expect(w.findAll('tbody tr')).toHaveLength(3);
        expect(w.text()).toContain('Offen');
        expect(w.text()).toContain('Freigegeben');
        expect(w.text()).toContain('Abgelaufen');
        expect(w.findAll('[data-test=approve]')).toHaveLength(1);
        expect(w.findAll('[data-test=revoke]')).toHaveLength(1);
    });

    it('gibt mit angepasster, kürzerer Dauer frei', async () => {
        const calls = stub([grant('a', 'requested')]);
        const w = await mountPage();
        await w.find('[data-test=approve]').trigger('click');
        const input = document.body.querySelector<HTMLInputElement>('input[type=number]')!;
        input.value = '30'; input.dispatchEvent(new Event('input'));
        await flushPromises();
        (document.body.querySelector('[data-test=confirm-approve]') as HTMLElement).click();
        await flushPromises();
        expect(calls.find((c) => c.method === 'POST')).toMatchObject({ url: '/api/v1/support-access/a/approve', body: { duration_minutes: 30 } });
        w.unmount();
    });

    it('lehnt ab und widerruft', async () => {
        const calls = stub([grant('a', 'requested'), grant('b', 'approved', { expires_at: '2026-12-31T12:00:00Z' })]);
        const w = await mountPage();
        await w.find('[data-test=deny]').trigger('click');
        await w.find('[data-test=revoke]').trigger('click');
        await flushPromises();
        expect(calls.filter((c) => c.method === 'POST').map((c) => c.url)).toEqual(['/api/v1/support-access/a/deny', '/api/v1/support-access/b/revoke']);
    });

    it('zeigt Leerzustand, Serverfehler und Ladefehler', async () => {
        stub([]);
        expect((await mountPage()).text()).toContain('Keine Anfragen');
        vi.unstubAllGlobals();
        stub([grant('a', 'requested')], { url: '/api/v1/support-access/a/deny', status: 422, body: { message: 'Diese Anfrage ist nicht mehr offen.' } });
        const w = await mountPage();
        await w.find('[data-test=deny]').trigger('click');
        await flushPromises();
        expect(useToastStore().items.at(-1)).toMatchObject({ tone: 'error', message: 'Diese Anfrage ist nicht mehr offen.' });
        vi.unstubAllGlobals();
        stub([], { url: '/api/v1/support-access', status: 500, body: {} });
        expect((await mountPage()).text()).toContain('konnten nicht geladen werden');
    });
});

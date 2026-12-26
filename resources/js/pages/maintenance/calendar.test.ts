import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import CalendarPage from './CalendarPage.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const day = (n: number) => { const d = new Date(); d.setDate(15); d.setDate(d.getDate() + n); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const item = (over: Record<string, unknown> = {}) => ({ id: 't1', kind: 'maintenance', title: 'Jahreswartung', date: day(0), planned_for: day(0), due_on: day(-2), overdue: false, device_name: 'Pumpe 1', site_name: 'Berlin', organization_name: 'Klinik', assignee_id: 'a1', assignee_name: 'Anna', ...over });

function stub(items: unknown[] = [item(), item({ id: 't2', kind: 'inspection', title: 'DGUV-Prüfung', date: day(1), planned_for: null, due_on: day(1) })], patch?: { status: number }) {
    const calls: { method: string; url: string; body?: string }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        calls.push({ method: init?.method ?? 'GET', url, body: init?.body as string | undefined });
        if (init?.method === 'PATCH') return { status: patch?.status ?? 200, ok: (patch?.status ?? 200) < 300, statusText: 'x', json: async () => ({ data: {} }) } as Response;
        if (url.startsWith('/api/v1/calendar')) return { status: 200, ok: true, json: async () => ({ data: items }) } as Response;
        if (url === '/api/v1/organizations') return { status: 200, ok: true, json: async () => ({ data: [{ id: 'o1', name: 'Klinik' }] }) } as Response;
        if (url === '/api/v1/sites') return { status: 200, ok: true, json: async () => ({ data: [{ id: 's1', name: 'Berlin' }] }) } as Response;
        return { status: 200, ok: true, json: async () => ({ data: [] }) } as Response;
    }));
    return calls;
}
async function mountPage(permissions = ['maintenance.view', 'maintenance.manage']) {
    const pinia = createPinia();
    setActivePinia(pinia);
    useAuthStore().user = me(permissions);
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<i/>' } }, { path: '/aufgaben/:id', name: 'task', component: { template: '<i/>' } }] });
    await router.push('/');
    const w = mount(CalendarPage, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return w;
}
beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Wartungs-/Prüfkalender', () => {
    it('zeigt Wartungen und Prüfungen im Monatsraster mit Links zur Aufgabe und dem Hinweis zur Frist', async () => {
        const calls = stub();
        const w = await mountPage();
        const entries = w.findAll('[data-test=entry]');
        expect(entries).toHaveLength(2);
        expect(entries[0].find('a').attributes('href')).toBe('/aufgaben/t1');
        expect(entries[1].text()).toContain('Prüfung');
        expect(w.find('[data-test=deadline-note]').text()).toContain('verschiebt keine Frist');
        expect(calls.some((c) => /^\/api\/v1\/calendar\?from=\d{4}-\d\d-\d\d&to=\d{4}-\d\d-\d\d$/.test(c.url))).toBe(true);
        expect(w.findAll('[data-day]').length % 7).toBe(0);
    });

    it('wechselt Ansicht und Zeitraum und lädt neu; Listenansicht ohne Zeitraum', async () => {
        const calls = stub();
        const w = await mountPage();
        const title = w.find('[data-test=range-title]').text();
        await w.find('[data-test=next]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=range-title]').text()).not.toBe(title);
        await w.find('[data-test=view-week]').trigger('click');
        await flushPromises();
        expect(w.findAll('[data-day]')).toHaveLength(7);
        await w.find('[data-test=view-list]').trigger('click');
        await flushPromises();
        expect(calls[calls.length - 1].url).toBe('/api/v1/calendar');
        expect(w.find('[data-test=list]').exists()).toBe(true);
        expect(w.find('[data-test=view-list]').attributes('aria-pressed')).toBe('true');
    });

    it('Filter nach Kunde, Standort und Techniker gehen als Parameter mit', async () => {
        const calls = stub();
        const w = await mountPage();
        await w.find('[data-test=view-list]').trigger('click');
        await flushPromises();
        for (const [sel, v] of [['filter-customer', 'o1'], ['filter-site', 's1'], ['filter-technician', 'a1']] as const) {
            const el = w.find(`[data-test=${sel}] select`);
            (el.element as HTMLSelectElement).value = v;
            await el.trigger('change');
            await flushPromises();
        }
        expect(calls[calls.length - 1].url).toBe('/api/v1/calendar?organization_id=o1&site_id=s1&assignee_id=a1');
    });

    it('Termin ändern: Hinweis, dass die Frist bleibt; speichert nur planned_for', async () => {
        const calls = stub();
        const w = await mountPage();
        await w.find('[data-test=move]').trigger('click');
        await flushPromises();
        expect(document.body.textContent).toContain('verschiebt die Frist nicht');
        const input = document.body.querySelector('[data-test=move-date] input') as HTMLInputElement;
        input.value = '2027-04-05';
        input.dispatchEvent(new Event('input'));
        (document.body.querySelector('[data-test=move-save]') as HTMLButtonElement).click();
        await flushPromises();
        const patch = calls.find((c) => c.method === 'PATCH')!;
        expect(patch.url).toBe('/api/v1/maintenance-tasks/t1');
        expect(JSON.parse(patch.body!)).toEqual({ planned_for: '2027-04-05' });
    });

    it('Techniker ohne Verwalten-Recht: kein Techniker-Filter, keine Terminänderung, Hinweis auf eigene Aufgaben', async () => {
        stub();
        const w = await mountPage(['maintenance.view']);
        expect(w.find('[data-test=filter-technician]').exists()).toBe(false);
        expect(w.find('[data-test=move]').exists()).toBe(false);
        expect(w.find('[data-test=own-only]').exists()).toBe(true);
    });

    it('Leer- und Fehlerzustand; vier Sprachen', async () => {
        stub([]);
        const w = await mountPage();
        expect(w.find('[data-test=empty]').exists()).toBe(true);
        for (const [l, text] of [['en', 'Maintenance and inspection calendar'], ['ru', 'Календарь обслуживания и проверок'], ['tr', 'Bakım ve muayene takvimi']] as const) {
            i18n.global.locale.value = l;
            await flushPromises();
            expect(w.text()).toContain(text);
        }
        document.body.innerHTML = '';
        vi.stubGlobal('fetch', vi.fn(async () => ({ status: 500, ok: false, statusText: 'x', json: async () => ({}) }) as Response));
        i18n.global.locale.value = 'de';
        const bad = await mountPage();
        expect(bad.find('[data-test=retry]').exists()).toBe(true);
    });
});

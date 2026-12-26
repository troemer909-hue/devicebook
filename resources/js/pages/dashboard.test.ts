import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../i18n';
import { useAuthStore, type SessionUser } from '../stores/auth';
import DashboardPage from './DashboardPage.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const counts = (over: Record<string, unknown> = {}) => ({ devices_registered: 12, devices_active: 9, devices_blocked: 1, devices_fault: 2, devices_unclear: 0, deadlines_soon: 3, deadlines_overdue: 4, appointments: 2, service_requests: null, warranties_expiring: null, ...over });
const summary = (over: Record<string, unknown> = {}, scope = 'service') => ({ scope, counts: counts(over), appointment_days: 14 });
const deadline = { id: 'x1', device_id: 'd1', device_name: 'Pumpe 1', kind: 'maintenance', status: 'overdue', due_on: '2027-01-01', days_remaining: -3, task_id: 't1' };

function stub(over: Record<string, unknown> = {}, fail: string[] = []) {
    const calls: string[] = [];
    const data: Record<string, unknown> = {
        '/api/v1/dashboard': summary(), '/api/v1/dashboard/deadlines': [deadline, { ...deadline, id: 'x2', device_id: 'd2', device_name: 'Pumpe 2', status: 'soon', days_remaining: 5, task_id: null }],
        '/api/v1/dashboard/appointments': [{ id: 't9', kind: 'maintenance', title: 'Jahreswartung', planned_for: '2027-02-02', device_id: 'd1', device_name: 'Pumpe 1' }],
        '/api/v1/sites': [{ id: 's1', name: 'Berlin' }], '/api/v1/catalog/manufacturers': [{ id: 'm1', name: 'ALVI' }], '/api/v1/catalog/device-types': [{ id: 'ty1', name: 'Pumpe' }], ...over,
    };
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
        calls.push(url);
        const [path, qs] = url.split('?');
        if (fail.includes(path)) return { status: 500, ok: false, statusText: 'x', json: async () => ({}) } as Response;
        let body = data[path];
        if (path === '/api/v1/dashboard/devices') body = qs?.includes('status=blocked') ? [{ id: 'd5', name: 'Sterilisator', serial_number: null, site_name: 'Berlin', status: 'blocked' }] : [];
        return { status: 200, ok: true, json: async () => ({ data: body ?? [] }) } as Response;
    }));
    return calls;
}
async function mountPage(permissions = ['devices.view']) {
    const pinia = createPinia();
    setActivePinia(pinia);
    useAuthStore().user = me(permissions);
    const router = createRouter({ history: createMemoryHistory(), routes: [
        { path: '/', name: 'dashboard', component: { template: '<i/>' } }, { path: '/geraete/:id', name: 'device', component: { template: '<i/>' } }, { path: '/aufgaben/:id', name: 'task', component: { template: '<i/>' } }, { path: '/geraete', name: 'devices', component: { template: '<i/>' } }, { path: '/wartungen', name: 'calendar', component: { template: '<i/>' } },
    ] });
    await router.push('/');
    const w = mount(DashboardPage, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return { w, router };
}
const set = async (sel: string, v: string) => { const el = document.body.querySelector(sel) as HTMLSelectElement; el.value = v; el.dispatchEvent(new Event('change')); await flushPromises(); };

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Dashboard', () => {
    it('zeigt Kennzahlenkacheln; nicht gebaute Bereiche als „noch nicht verfügbar“', async () => {
        stub();
        const { w } = await mountPage();
        expect(w.find('[data-test=tile-active]').text()).toContain('9');
        expect(w.find('[data-test=tile-active]').text()).toContain('von 12 registrierten');
        expect(w.find('[data-test=tile-overdue]').text()).toContain('4');
        expect(w.find('[data-test=tile-serviceRequests]').text()).toContain('Noch nicht verfügbar');
        expect(w.find('[data-test=tile-instruments]').exists()).toBe(false);
    });

    it('listet Fristen, Termine und gesperrte Geräte mit Navigation zum Vorgang', async () => {
        stub();
        const { w } = await mountPage();
        const rows = w.findAll('[data-test=deadline-row]');
        expect(rows).toHaveLength(2);
        expect(rows[0].text()).toContain('3 Tage überfällig');
        expect(rows[1].text()).toContain('in 5 Tagen');
        expect(rows[0].find('a').attributes('href')).toBe('/aufgaben/t1');
        expect(rows[1].find('a').attributes('href')).toBe('/geraete/d2');
        expect(w.find('[data-test=appointment-row] a').attributes('href')).toBe('/aufgaben/t9');
        expect(w.find('[data-test=blocked-row]').text()).toContain('Sterilisator');
        expect(w.find('[data-test=fault-row]').exists()).toBe(false);
        expect(w.find('[data-test=faults]').text()).toContain('Keine Störungen');
    });

    it('Filter laden Kennzahlen und Listen mit denselben Parametern neu', async () => {
        const calls = stub();
        const { w } = await mountPage();
        await set('[data-test=filter-site] select', 's1');
        await set('[data-test=filter-status] select', 'blocked');
        const last = calls.filter((c) => c.startsWith('/api/v1/dashboard'));
        expect(last.some((c) => c === '/api/v1/dashboard?site_id=s1&status=blocked')).toBe(true);
        expect(last.some((c) => c.startsWith('/api/v1/dashboard/deadlines?site_id=s1&status=blocked'))).toBe(true);
        await w.find('[data-test=reset]').trigger('click');
        await flushPromises();
        expect(calls[calls.length - 1].includes('site_id')).toBe(false);
    });

    it('Kacheln verlinken auf die gefilterte Geräteliste bzw. den Kalender und übernehmen Dashboard-Filter', async () => {
        stub();
        const { w, router } = await mountPage();
        const href = (k: string) => w.find(`[data-test=tile-${k}] a`).attributes('href');
        expect(href('blocked')).toBe('/geraete?operating_status=blocked');
        expect(href('overdue')).toBe('/geraete?deadline_status=overdue');
        expect(href('appointments')).toBe('/wartungen');
        expect(href('serviceRequests')).toBe('/service');
        expect(href('warranties')).toBe('/garantien');
        await set('[data-test=filter-site] select', 's1');
        await set('[data-test=filter-status] select', 'fault');
        expect(href('soon')).toBe('/geraete?site_id=s1&operating_status=fault&deadline_status=soon');
        expect(router).toBeTruthy();
    });

    it('Kundensicht: Messmittel-Kachel nur für Service; Katalog-Filter ohne Recht bleiben leer', async () => {
        stub({ '/api/v1/dashboard': summary({ instruments_overdue: 1, instruments_soon: 2 }) }, ['/api/v1/catalog/manufacturers', '/api/v1/catalog/device-types']);
        const { w } = await mountPage();
        expect(w.find('[data-test=tile-instruments]').text()).toContain('3');
        expect(w.find('[data-test=filter-manufacturer] select').findAll('option')).toHaveLength(1);
        document.body.innerHTML = '';
        stub({ '/api/v1/dashboard': summary({}, 'customer') });
        const c = await mountPage();
        expect(c.w.text()).toContain('Überblick über Ihre Geräte');
    });

    it('zeigt Leer- und Fehlerzustand mit erneutem Versuch', async () => {
        stub({ '/api/v1/dashboard/deadlines': [], '/api/v1/dashboard/appointments': [] });
        const ok = await mountPage();
        expect(ok.w.text()).toContain('Keine bald fälligen oder überfälligen Fristen');
        expect(ok.w.text()).toContain('Keine anstehenden Termine');
        document.body.innerHTML = '';
        stub({}, ['/api/v1/dashboard']);
        const bad = await mountPage();
        expect(bad.w.find('[data-test=retry]').exists()).toBe(true);
        expect(bad.w.text()).toContain('konnte nicht geladen werden');
    });

    it('ist in allen vier Sprachen beschriftet', async () => {
        stub();
        const { w } = await mountPage();
        for (const [l, text] of [['en', 'Active devices'], ['ru', 'Активные устройства'], ['tr', 'Aktif cihazlar']] as const) {
            i18n.global.locale.value = l;
            await flushPromises();
            expect(w.find('[data-test=tile-active]').text()).toContain(text);
        }
    });
});

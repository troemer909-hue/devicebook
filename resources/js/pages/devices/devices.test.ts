import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import DevicePage from './DevicePage.vue';
import DevicesPage from './DevicesPage.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u1', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const VIEW = ['devices.view', 'catalog.view', 'sites.view'];
const MANAGE = [...VIEW, 'devices.manage', 'organizations.view'];
const device = (over: Record<string, unknown> = {}) => ({
    id: 'd1', organization_id: 'o1', organization_name: 'Kunde Eins', site_id: 's1', site_name: 'Standort Eins', room_id: null, department_id: null, device_type_id: 't1', device_type_name: 'Laser',
    device_type_version_id: 'v1', device_model_name: null, manufacturer_name: 'Eigenwerk', name: 'Laser 1', serial_number: 'SN1', inventory_number: null, purchased_on: null, commissioned_on: null,
    operating_status: 'active', values: { leistung: 10 }, incomplete: false, decommissioned_on: null, decommission_reason: null,
    assignments: [{ site_id: 's1', room_id: null, department_id: null, valid_from: '2026-01-01T00:00:00Z', valid_until: null }], status_events: [{ status: 'active', previous_status: null, reason: null, user_name: 'U', occurred_at: '2026-01-01T00:00:00Z' }], ...over,
});
const version = { id: 'v1', groups: [], fields: [{ id: 'f1', field_group_id: null, key: 'leistung', type: 'decimal', label: 'Leistung', description: null, unit: 'W', required: true, searchable: false, filterable: true, visibility: 'customer_visible', sort_order: 1, options: null, rules: null }] };
const base: Record<string, unknown> = {
    'GET /api/v1/sites': [{ id: 's1', name: 'Standort Eins', organization_id: 'o1' }, { id: 's2', name: 'Standort Zwei', organization_id: 'o1' }],
    'GET /api/v1/catalog/manufacturers': [{ id: 'h1', name: 'Eigenwerk' }], 'GET /api/v1/catalog/device-types': [{ id: 't1', name: 'Laser' }], 'GET /api/v1/organizations': [{ id: 'o1', name: 'Kunde Eins' }],
    'GET /api/v1/documents?device_id=d1': [], 'GET /api/v1/catalog/device-type-versions/v1': version, 'GET /api/v1/sites/s1/rooms': [], 'GET /api/v1/sites/s1/departments': [],
};

function stub(handlers: Record<string, unknown>, meta: Record<string, unknown> = { current_page: 1, last_page: 1, total: 2 }) {
    const calls: { method: string; url: string; body?: any }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const key = Object.keys(handlers).find((k) => k === `${method} ${url}` || (k.endsWith('*') && `${method} ${url}`.startsWith(k.slice(0, -1))));
        const h = key ? handlers[key] : {};
        if (h instanceof Response) return h;
        return { status: 200, ok: true, json: async () => ({ data: h, meta }) } as Response;
    }));
    return calls;
}
async function mountPage(component: any, permissions: string[], path: string) {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions);
    const stubC = { template: '<i/>' };
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/geraete', name: 'devices', component: stubC }, { path: '/geraete/:id', name: 'device', component: stubC }] });
    await router.push(path);
    const w = mount(component, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return { w, router, pinia };
}
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const set = (el: Element | null, v: string) => { const i = el as HTMLInputElement; i.value = v; i.dispatchEvent(new Event('input')); i.dispatchEvent(new Event('change')); };

const rows = [
    { ...device(), id: 'd1', name: 'Laser 1', operating_status: 'active' },
    { ...device(), id: 'd2', name: 'Laser 2', operating_status: 'blocked', incomplete: true },
];

beforeEach(() => { i18n.global.locale.value = 'de'; localStorage.clear(); });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Geräteliste', () => {
    it('zeigt Betriebs- und Fristenstatus getrennt als Spalten und Karten für Smartphones', async () => {
        stub({ ...base, 'GET /api/v1/devices*': rows });
        const { w } = await mountPage(DevicesPage, VIEW, '/geraete');
        expect(w.findAll('[data-test=row-link]').map((a) => a.text())).toEqual(['Laser 1', 'Laser 2']);
        expect(w.findAll('[data-test=operating]').map((p) => p.text())).toEqual(['Aktiv', 'Gesperrt']);
        expect(w.findAll('[data-test=deadline]').every((p) => p.text() === 'Nicht bewertbar')).toBe(true);
        expect(w.findAll('thead th').map((th) => th.text())).toEqual(expect.arrayContaining(['Betriebsstatus', 'Fristenstatus']));
        expect(w.findAll('[data-test=card]')).toHaveLength(2);
        expect(w.text()).toContain('unvollständig');
        expect(w.find('[data-test=create]').exists()).toBe(false);
    });

    it('filtert, sortiert und blättert über die Schnittstelle', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices*': rows }, { current_page: 1, last_page: 3, total: 60 });
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const { w } = await mountPage(DevicesPage, VIEW, '/geraete');
        set(w.find('[data-test=search] input').element, 'Laser');
        set(w.find('[data-test=status-filter] select').element, 'blocked');
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();
        vi.useRealTimers();
        const last = () => calls.filter((c) => c.url.startsWith('/api/v1/devices?')).at(-1)!.url;
        expect(last()).toContain('q=Laser');
        expect(last()).toContain('operating_status=blocked');
        await click(w.find('thead button').element);
        expect(last()).toContain('sort=name');
        expect(w.find('[data-test=pageinfo]').text()).toContain('Seite 1 von 3');
        await click(w.find('[data-test=next]').element);
        expect(last()).toContain('page=2');
    });

    it('übernimmt Filter aus der Adresse (z. B. von den Dashboard-Kacheln)', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices*': rows });
        const { w } = await mountPage(DevicesPage, VIEW, '/geraete?operating_status=blocked&deadline_status=overdue&site_id=s1');
        const first = calls.filter((c) => c.url.startsWith('/api/v1/devices?'))[0].url;
        expect(first).toContain('operating_status=blocked');
        expect(first).toContain('deadline_status=overdue');
        expect(first).toContain('site_id=s1');
        expect((w.find('[data-test=status-filter] select').element as HTMLSelectElement).value).toBe('blocked');
        expect((w.find('[data-test=deadline-filter] select').element as HTMLSelectElement).value).toBe('overdue');
    });

    it('speichert Filter lokal und wendet sie wieder an', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices*': rows });
        const { w } = await mountPage(DevicesPage, VIEW, '/geraete');
        set(w.find('[data-test=search] input').element, 'Röntgen');
        await click(w.find('[data-test=save-filter]').element);
        set(document.querySelector('[data-test=filter-name] input'), 'Meine Suche');
        await flushPromises();
        await click(document.querySelector('[data-test=save-filter-confirm]'));
        expect(JSON.parse(localStorage.getItem('devicebook.deviceFilters.u1')!)[0]).toMatchObject({ name: 'Meine Suche', q: 'Röntgen' });
        expect(useToastStore().items.some((i) => i.message === 'Filter gespeichert.')).toBe(true);
        set(w.find('[data-test=search] input').element, '');
        const sel = w.find('[data-test=saved-filter] select');
        (sel.element as HTMLSelectElement).value = '';
        await sel.trigger('change');
        (sel.element as HTMLSelectElement).value = 'Meine Suche';
        await sel.trigger('change');
        expect((w.find('[data-test=search] input').element as HTMLInputElement).value).toBe('Röntgen');
        expect(calls.length).toBeGreaterThan(0);
    });

    it('zeigt Leerzustand und Fehler mit Wiederholen', async () => {
        stub({ ...base, 'GET /api/v1/devices*': [] }, { current_page: 1, last_page: 1, total: 0 });
        const empty = await mountPage(DevicesPage, VIEW, '/geraete');
        expect(empty.w.text()).toContain('Noch keine Geräte');
        document.body.innerHTML = '';
        vi.stubGlobal('fetch', vi.fn(async () => { throw new Error('offline'); }));
        const { w } = await mountPage(DevicesPage, VIEW, '/geraete');
        expect(w.find('[role=alert]').text()).toContain('konnten nicht geladen');
    });

    it('legt ein Gerät an und springt in die Geräteakte', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices*': rows, 'POST /api/v1/devices': { id: 'd9' } });
        const { w, router } = await mountPage(DevicesPage, MANAGE, '/geraete');
        await click(w.find('[data-test=create]').element);
        set(document.querySelector('[data-test=name] input'), 'Neues Gerät');
        await flushPromises();
        await click(document.querySelector('[data-test=save-create]'));
        const post = calls.find((c) => c.method === 'POST')!;
        expect(post.body).toMatchObject({ name: 'Neues Gerät', organization_id: 'o1', device_type_id: 't1', content_language: 'de' });
        expect(router.currentRoute.value.name).toBe('device');
        expect(router.currentRoute.value.params.id).toBe('d9');
    });
});

describe('Geräteakte', () => {
    it('zeigt Kopf, Register und Übersicht; weitere Register sind Leerzustände', async () => {
        stub({ ...base, 'GET /api/v1/devices/d1': device() });
        const { w } = await mountPage(DevicePage, VIEW, '/geraete/d1');
        expect(w.find('h1').text()).toBe('Laser 1');
        expect(w.find('[data-test=operating]').text()).toBe('Aktiv');
        expect(w.find('[data-test=deadline]').text()).toBe('Nicht bewertbar');
        expect(w.findAll('[role=tab]').map((t) => t.text())).toEqual(['Übersicht', 'Stammdaten', 'Technische Daten', 'Komponenten', 'Dokumente', 'Verlauf', 'Installation und Einweisung']);
        expect(w.find('[data-test=deadlines-empty]').exists()).toBe(true);
        await click(w.findAll('[role=tab]')[6].element);
        expect(w.find('[data-test=panel-empty]').text()).toContain('Installation');
        await click(w.findAll('[role=tab]')[4].element);
        expect(w.find('[data-test=panel-documents]').exists()).toBe(true);
    });

    it('Leserechte: Stammdaten und Werte nur lesbar', async () => {
        stub({ ...base, 'GET /api/v1/devices/d1': device() });
        const { w } = await mountPage(DevicePage, VIEW, '/geraete/d1');
        await click(w.findAll('[role=tab]')[1].element);
        expect(w.find('[data-test=save-master]').exists()).toBe(false);
        expect(w.find('[data-test=readonly]').exists()).toBe(true);
        expect((w.find('[data-test=name] input').element as HTMLInputElement).disabled).toBe(true);
        await click(w.findAll('[role=tab]')[2].element);
        expect(w.find('[data-test=values-readonly]').text()).toContain('10 W');
        expect(w.find('[data-test=decommission]').exists()).toBe(false);
    });

    it('bearbeitet Stammdaten und technische Daten und zeigt Serverfehler am Feld', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices/d1': device(), 'PATCH /api/v1/devices/d1': device({ name: 'Neu' }) });
        const { w } = await mountPage(DevicePage, MANAGE, '/geraete/d1');
        await click(w.findAll('[role=tab]')[1].element);
        set(w.find('[data-test=name] input').element, 'Neu');
        await click(w.find('[data-test=save-master]').element);
        expect(calls.find((c) => c.method === 'PATCH')!.body).toMatchObject({ name: 'Neu', serial_number: 'SN1', site_id: 's1' });
        expect(useToastStore().items.some((i) => i.message === 'Gespeichert.')).toBe(true);
        await click(w.findAll('[role=tab]')[2].element);
        set(w.find('[data-test=field-leistung] input').element, '55');
        await click(w.find('[data-test=save-values]').element);
        expect(calls.filter((c) => c.method === 'PATCH').at(-1)!.body).toEqual({ values: { leistung: '55' } });
        // Serverfehler (Dublette) erscheint am Feld
        vi.stubGlobal('fetch', vi.fn(async () => ({ status: 422, ok: false, json: async () => ({ message: 'x', errors: { serial_number: ['Ein Gerät mit diesem Hersteller und dieser Seriennummer ist bereits erfasst.'] } }) }) as Response));
        await click(w.findAll('[role=tab]')[1].element);
        await click(w.find('[data-test=save-master]').element);
        expect(w.find('[data-test=serial]').text()).toContain('bereits erfasst');
    });

    it('nimmt ein Gerät außer Betrieb (nur mit Recht) und sperrt danach die Bearbeitung', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices/d1': device(), 'POST /api/v1/devices/d1/decommission': device({ operating_status: 'out_of_service', decommissioned_on: '2026-02-01', decommission_reason: 'Defekt' }) });
        const { w } = await mountPage(DevicePage, [...MANAGE, 'devices.decommission'], '/geraete/d1');
        await click(w.find('[data-test=decommission]').element);
        set(document.querySelector('[data-test=dec-reason] input'), 'Defekt');
        await flushPromises();
        await click(document.querySelector('[data-test=dec-confirm]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toMatchObject({ reason: 'Defekt' });
        expect(w.find('[data-test=decommissioned]').text()).toContain('2026-02-01');
        expect(w.find('[data-test=operating]').text()).toBe('Außer Betrieb');
        expect(w.find('[data-test=decommission]').exists()).toBe(false);
        await click(w.findAll('[role=tab]')[1].element);
        expect(w.find('[data-test=save-master]').exists()).toBe(false);
    });

    it('zeigt die Übergabe nur der Serviceorganisation und nicht bei außer Betrieb genommenen Geräten', async () => {
        stub({ ...base, 'GET /api/v1/devices/d1': device() });
        expect((await mountPage(DevicePage, [...MANAGE], '/geraete/d1')).w.find('[data-test=handover]').exists()).toBe(false);
        stub({ ...base, 'GET /api/v1/devices/d1': device() });
        expect((await mountPage(DevicePage, [...MANAGE, 'devices.handover'], '/geraete/d1')).w.find('[data-test=handover]').exists()).toBe(true);
        stub({ ...base, 'GET /api/v1/devices/d1': device({ decommissioned_on: '2026-01-01', operating_status: 'out_of_service' }) });
        expect((await mountPage(DevicePage, [...MANAGE, 'devices.handover'], '/geraete/d1')).w.find('[data-test=handover]').exists()).toBe(false);
    });

    it('zeigt einen Fehlerzustand mit Rückweg', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => { throw new Error('offline'); }));
        const { w } = await mountPage(DevicePage, VIEW, '/geraete/d1');
        expect(w.find('[role=alert]').text()).toContain('konnten nicht geladen');
    });
});

describe('Geräteakte: Betriebsstatus und Komponenten', () => {
    it('sperrt mit Begründung; aufheben nur mit Recht', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices/d1': device(), 'POST /api/v1/devices/d1/block': device({ operating_status: 'blocked' }) });
        const { w } = await mountPage(DevicePage, MANAGE, '/geraete/d1');
        expect(w.find('[data-test=release]').exists()).toBe(false);
        await click(w.find('[data-test=block]').element);
        expect((document.querySelector('[data-test=status-confirm]') as HTMLButtonElement).disabled).toBe(true);
        set(document.querySelector('[data-test=status-reason] input'), 'Sicherheitsrisiko');
        await flushPromises();
        await click(document.querySelector('[data-test=status-confirm]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toEqual({ reason: 'Sicherheitsrisiko' });
        expect(w.find('[data-test=operating]').text()).toBe('Gesperrt');
        expect(w.find('[data-test=block]').exists()).toBe(false);
        expect(w.find('[data-test=status-set]').exists()).toBe(false);
        expect(w.find('[data-test=release]').exists()).toBe(false); // ohne devices.release
    });

    it('zeigt Freigabe nur mit Recht und sendet die Begründung', async () => {
        const calls = stub({ ...base, 'GET /api/v1/devices/d1': device({ operating_status: 'blocked' }), 'POST /api/v1/devices/d1/release': device() });
        const { w } = await mountPage(DevicePage, [...MANAGE, 'devices.release'], '/geraete/d1');
        await click(w.find('[data-test=release]').element);
        set(document.querySelector('[data-test=status-reason] input'), 'Geprüft');
        await flushPromises();
        await click(document.querySelector('[data-test=status-confirm]'));
        expect(calls.find((c) => c.url.endsWith('/release'))!.body).toEqual({ reason: 'Geprüft' });
        expect(w.find('[data-test=operating]').text()).toBe('Aktiv');
    });

    const link = (over: Record<string, unknown> = {}) => ({ id: 'l1', child_device_id: 'd2', child_name: 'Akku', child_serial_number: 'A1', label: 'Akku', attached_at: '2026-01-01T00:00:00Z', detached_at: null, detach_reason: null, active: true, ...over });

    it('listet Komponenten samt Historie und tauscht eine Komponente', async () => {
        const calls = stub({
            ...base, 'GET /api/v1/devices/d1': device(), 'GET /api/v1/devices/d1/components': [link(), link({ id: 'l0', child_name: 'Alter Akku', active: false, detached_at: '2025-12-01T00:00:00Z', detach_reason: 'Defekt' })],
            'GET /api/v1/devices/?organization_id=o1&per_page=100': [{ id: 'd1', name: 'Laser 1' }, { id: 'd2', name: 'Akku' }, { id: 'd3', name: 'Neuer Akku' }], 'POST /api/v1/device-components/l1/swap': link({ id: 'l2', child_device_id: 'd3' }),
        });
        const { w } = await mountPage(DevicePage, MANAGE, '/geraete/d1');
        await click(w.findAll('[role=tab]')[3].element);
        expect(w.find('[data-test=active-links]').text()).toContain('Akku');
        expect(w.find('[data-test=ended-links]').text()).toContain('Alter Akku');
        await click(w.find('[data-test=swap]').element);
        const options = [...document.querySelectorAll('[data-test=link-child] option')].map((o) => o.textContent);
        expect(options).toEqual(['Neuer Akku']); // weder das Gerät selbst noch die verbaute Komponente
        set(document.querySelector('[data-test=link-reason] input'), 'Verschlissen');
        await flushPromises();
        await click(document.querySelector('[data-test=link-confirm]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toEqual({ child_device_id: 'd3', reason: 'Verschlissen' });
    });

    it('Leserechte: keine Schaltflächen für Komponenten', async () => {
        stub({ ...base, 'GET /api/v1/devices/d1': device(), 'GET /api/v1/devices/d1/components': [link()] });
        const { w } = await mountPage(DevicePage, VIEW, '/geraete/d1');
        await click(w.findAll('[role=tab]')[3].element);
        expect(w.find('[data-test=attach]').exists()).toBe(false);
        expect(w.find('[data-test=swap]').exists()).toBe(false);
        expect(w.find('[data-test=block]').exists()).toBe(false);
    });
});

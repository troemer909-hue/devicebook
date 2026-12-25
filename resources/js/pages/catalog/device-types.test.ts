import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import DeviceTypeEditorPage from './DeviceTypeEditorPage.vue';
import DeviceTypesPage from './DeviceTypesPage.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const MANAGE = ['catalog.view', 'catalog.manage'];
const field = (key: string, over: Record<string, unknown> = {}) => ({ id: `f-${key}`, field_group_id: null, key, type: 'text', label: key.toUpperCase(), description: null, unit: null, required: false, searchable: false, filterable: false, visibility: 'customer_visible', sort_order: 1, options: null, rules: null, ...over });
const version = (over: Record<string, unknown> = {}) => ({ id: 'v1', device_type_id: 't1', version: 1, status: 'draft', source: null, notes: null, approved_by: null, approved_at: null, is_global: false, groups: [], fields: [], ...over });
const type = (over: Record<string, unknown> = {}) => ({ id: 't1', name: 'Server', category_id: null, is_global: false, editable: true, versions: [{ id: 'v1', version: 1, status: 'draft' }], ...over });

function stub(handlers: Record<string, unknown>, fail: Record<string, { status: number; body: unknown }> = {}) {
    const calls: { method: string; url: string; body?: any }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const f = fail[`${method} ${url}`];
        if (f) return { status: f.status, ok: false, statusText: 'x', json: async () => f.body } as Response;
        const h = handlers[`${method} ${url}`];
        return { status: 200, ok: true, json: async () => ({ data: typeof h === 'function' ? (h as () => unknown)() : (h ?? {}) }) } as Response;
    }));
    return calls;
}
async function mountPage(component: any, permissions: string[], path = '/') {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions);
    const router = createRouter({ history: createMemoryHistory(), routes: [
        { path: '/', name: 'dashboard', component: { template: '<i/>' } },
        { path: '/katalog', name: 'catalog', component: { template: '<i/>' } },
        { path: '/katalog/typen/:id', name: 'device-type', component: { template: '<i/>' } },
    ] });
    await router.push(path);
    const w = mount(component, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return { w, router };
}
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const set = (el: Element | null, v: string) => { const i = el as HTMLInputElement; i.value = v; i.dispatchEvent(new Event('input')); i.dispatchEvent(new Event('change')); };

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Gerätetypen: Liste', () => {
    const base = { 'GET /api/v1/catalog/device-types': [type(), type({ id: 't2', name: 'Global-Laser', is_global: true, editable: false, versions: [{ id: 'g1', version: 2, status: 'approved' }] })], 'GET /api/v1/catalog/categories': [] };

    it('zeigt Typen mit Stand und kennzeichnet globale', async () => {
        stub(base);
        const { w } = await mountPage(DeviceTypesPage, MANAGE);
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(w.text()).toContain('v1 · Entwurf');
        expect(w.text()).toContain('v2 · Freigegeben');
        expect(w.text()).toContain('Global');
    });

    it('legt einen Typ an und öffnet den Editor', async () => {
        const calls = stub({ ...base, 'POST /api/v1/catalog/device-types': { id: 'neu' } });
        const { w, router } = await mountPage(DeviceTypesPage, MANAGE);
        await w.find('[data-test=create]').trigger('click');
        set(document.body.querySelector('input'), 'Feuerlöscher');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-create]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toMatchObject({ name: 'Feuerlöscher', category_id: null, content_language: 'de' });
        expect(router.currentRoute.value.params.id).toBe('neu');
        w.unmount();
    });

    it('leitet eine Kopie ab; ohne Pflegerecht gibt es keine Aktionen zum Ändern', async () => {
        const calls = stub({ ...base, 'POST /api/v1/catalog/device-types/t2/copy': { id: 'kopie' } });
        const { w, router } = await mountPage(DeviceTypesPage, MANAGE);
        await w.findAll('[data-test=copy]')[1].trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.url === '/api/v1/catalog/device-types/t2/copy')).toBe(true);
        expect(router.currentRoute.value.params.id).toBe('kopie');
        const ro = await mountPage(DeviceTypesPage, ['catalog.view']);
        expect(ro.w.find('[data-test=create]').exists()).toBe(false);
        expect(ro.w.find('[data-test=copy]').exists()).toBe(false);
    });
});

describe('Gerätetypen: Editor', () => {
    const open = (v = version(), t = type(), extra: Record<string, unknown> = {}) => ({
        'GET /api/v1/catalog/device-types/t1': t, 'GET /api/v1/catalog/device-type-versions/v1': v, ...extra,
    });

    it('legt ein Feld mit Auswahlwerten und Regeln an', async () => {
        const calls = stub(open());
        const { w } = await mountPage(DeviceTypeEditorPage, MANAGE, '/katalog/typen/t1');
        await w.find('[data-test=add-field]').trigger('click');
        set(document.body.querySelector('[data-test=key] input'), 'klasse');
        set(document.body.querySelector('[data-test=label] input'), 'Schutzklasse');
        const sel = document.body.querySelector('[data-test=type] select') as HTMLSelectElement;
        sel.value = 'select'; sel.dispatchEvent(new Event('change'));
        await flushPromises();
        set(document.body.querySelector('[data-test=options] textarea'), 'I | Klasse I\nII');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-field]'));
        const post = calls.find((c) => c.method === 'POST')!;
        expect(post.url).toBe('/api/v1/catalog/device-type-versions/v1/fields');
        expect(post.body).toMatchObject({ key: 'klasse', type: 'select', label: 'Schutzklasse', options: [{ value: 'I', label: 'Klasse I' }, { value: 'II', label: 'II' }], rules: null });
        w.unmount();
    });

    it('zeigt Serverfehler am Feld', async () => {
        stub(open(), { 'POST /api/v1/catalog/device-type-versions/v1/fields': { status: 422, body: { errors: { key: ['Dieser Schlüssel ist in der Version bereits vergeben.'] } } } });
        const { w } = await mountPage(DeviceTypeEditorPage, MANAGE, '/katalog/typen/t1');
        await w.find('[data-test=add-field]').trigger('click');
        set(document.body.querySelector('[data-test=key] input'), 'doppelt');
        set(document.body.querySelector('[data-test=label] input'), 'X');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-field]'));
        expect(document.body.textContent).toContain('bereits vergeben');
        w.unmount();
    });

    it('ordnet Felder per Pfeil und per Ziehen um', async () => {
        const fields = [field('a', { sort_order: 1 }), field('b', { sort_order: 2 }), field('c', { sort_order: 3 })];
        const calls = stub(open(version({ fields })));
        const { w } = await mountPage(DeviceTypeEditorPage, MANAGE, '/katalog/typen/t1');
        const keys = () => w.findAll('[data-test=fields] code').map((c) => c.text());
        expect(keys()).toEqual(['a', 'b', 'c']);
        await w.find('[data-test=field-b] [data-test=field-up]').trigger('click');
        await flushPromises();
        expect(calls.filter((c) => c.method === 'PATCH').map((c) => [c.url, c.body.sort_order])).toEqual([['/api/v1/catalog/field-definitions/f-b', 1], ['/api/v1/catalog/field-definitions/f-a', 2]]);
        calls.length = 0;
        await w.find('[data-test=field-a]').trigger('dragstart');
        await w.find('[data-test=field-c]').trigger('drop');
        await flushPromises();
        // a wird hinter c einsortiert: b=1, c=2, a=3
        expect(calls.filter((c) => c.method === 'PATCH').map((c) => [c.url.split('/').pop(), c.body.sort_order])).toEqual([['f-b', 1], ['f-c', 2], ['f-a', 3]]);
        expect(calls.some((c) => c.method === 'PATCH' && c.url.endsWith('f-a') && c.body.sort_order === 3)).toBe(true);
    });

    it('gibt frei, zieht zurück und leitet nur ohne Entwurf eine neue Version ab', async () => {
        const approved = version({ status: 'approved', approved_by: 'Anna' });
        const calls = stub(open(approved, type({ versions: [{ id: 'v1', version: 1, status: 'approved' }] }), { 'POST /api/v1/catalog/device-types/t1/versions': { id: 'v2' } }));
        const { w } = await mountPage(DeviceTypeEditorPage, MANAGE, '/katalog/typen/t1');
        expect(w.find('[data-test=locked]').exists()).toBe(true);
        expect(w.find('[data-test=add-field]').exists()).toBe(false);
        expect(w.find('[data-test=approve]').exists()).toBe(false);
        expect(w.text()).toContain('Freigegeben von Anna');
        await w.find('[data-test=derive]').trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.method === 'POST' && c.url.endsWith('/versions'))).toBe(true);
        await w.find('[data-test=withdraw]').trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.url.endsWith('/withdraw'))).toBe(true);

        vi.unstubAllGlobals();
        const c2 = stub(open());
        const d = await mountPage(DeviceTypeEditorPage, MANAGE, '/katalog/typen/t1');
        expect(d.w.find('[data-test=derive]').exists()).toBe(false); // Entwurf vorhanden
        await d.w.find('[data-test=approve]').trigger('click');
        await flushPromises();
        expect(c2.some((c) => c.url.endsWith('/v1/approve'))).toBe(true);
    });

    it('globale Typen und lesende Rollen können nichts ändern', async () => {
        stub(open(version({ is_global: true }), type({ is_global: true, editable: false })));
        const g = await mountPage(DeviceTypeEditorPage, MANAGE, '/katalog/typen/t1');
        expect(g.w.find('[data-test=add-field]').exists()).toBe(false);
        expect(g.w.find('[data-test=delete-type]').exists()).toBe(false);
        vi.unstubAllGlobals();
        stub(open());
        const r = await mountPage(DeviceTypeEditorPage, ['catalog.view'], '/katalog/typen/t1');
        expect(r.w.find('[data-test=add-field]').exists()).toBe(false);
        expect(r.w.find('[data-test=approve]').exists()).toBe(false);
    });

    it('zeigt die Vorschau gruppiert und prüft Eingaben über die API', async () => {
        const v = version({
            groups: [{ id: 'g1', name: 'Technik', sort_order: 1 }],
            fields: [
                field('serial', { required: true, field_group_id: 'g1', label: 'Seriennummer' }),
                field('power', { type: 'decimal', unit: 'kW', label: 'Leistung', field_group_id: 'g1', sort_order: 2 }),
                field('klasse', { type: 'select', label: 'Klasse', options: [{ value: 'I', label: 'Klasse I' }], sort_order: 3 }),
                field('tags', { type: 'multiselect', label: 'Tags', options: [{ value: 'a', label: 'A' }], sort_order: 4 }),
                field('mobil', { type: 'boolean', label: 'Mobil', sort_order: 5 }),
            ],
        });
        const calls = stub(open(v), { 'POST /api/v1/catalog/device-type-versions/v1/validate': { status: 422, body: { errors: { 'values.serial': ['Das Feld Seriennummer ist erforderlich.'] } } } });
        const { w } = await mountPage(DeviceTypeEditorPage, MANAGE, '/katalog/typen/t1');
        await w.findAll('[role=tab]')[1].trigger('click');
        await flushPromises();
        expect(w.find('[data-test=section-g1] legend').text()).toBe('Technik');
        expect(w.text()).toContain('Leistung (kW)');
        expect(w.find('[data-test=field-power] input').attributes('type')).toBe('number');
        expect(w.find('[data-test=field-klasse] select').exists()).toBe(true);
        expect(w.find('[data-test=field-mobil] input[type=checkbox]').exists()).toBe(true);
        set(w.find('[data-test=field-power] input').element, '3');
        await flushPromises();
        await w.find('[data-test=check]').trigger('click');
        await flushPromises();
        expect(calls.find((c) => c.url.endsWith('/validate'))!.body.values).toEqual({ power: '3' });
        expect(w.text()).toContain('Seriennummer ist erforderlich');
    });
});

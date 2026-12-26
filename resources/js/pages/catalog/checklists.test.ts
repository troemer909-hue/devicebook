import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import ChecklistEditorPage from './ChecklistEditorPage.vue';
import ChecklistsPage from './ChecklistsPage.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const MANAGE = ['catalog.view', 'catalog.manage'];
const item = (over: Record<string, unknown> = {}) => ({ id: 'i1', key: 'sicht', type: 'yes_no', label: 'Sichtprüfung', help_text: null, required: true, unit: null, target_nominal: null, target_min: null, target_max: null, source_kind: null, source_text: null, ...over });
const measurement = item({ key: 'druck', type: 'measurement', label: 'Betriebsdruck', unit: 'bar', target_nominal: 6, target_min: 5.5, target_max: 6.5, source_kind: 'manufacturer', source_text: 'Anleitung 4.2', required: false });
const ver = (over: Record<string, unknown> = {}) => ({ id: 'v1', checklist_id: 'c1', version: 1, status: 'draft', usable: false, approved_by: null, items: [item(), measurement], ...over });
const list = (versions = [{ id: 'v1', version: 1, status: 'draft' }]) => ({ id: 'c1', name: 'Jahreswartung', kind: 'maintenance', device_type_id: 't1', versions });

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
        { path: '/katalog/typen', name: 'device-types', component: { template: '<i/>' } },
        { path: '/katalog/checklisten', name: 'checklists', component: { template: '<i/>' } },
        { path: '/katalog/checklisten/:id', name: 'checklist', component: { template: '<i/>' } },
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

describe('Checklisten: Liste', () => {
    const base = { 'GET /api/v1/catalog/checklists': [list([{ id: 'v1', version: 2, status: 'approved' }])], 'GET /api/v1/catalog/device-types': [{ id: 't1', name: 'Server' }] };

    it('zeigt Checklisten mit Stand und Gerätetyp', async () => {
        stub(base);
        const { w } = await mountPage(ChecklistsPage, MANAGE);
        expect(w.text()).toContain('Jahreswartung');
        expect(w.text()).toContain('v2 · Freigegeben');
        expect(w.text()).toContain('Server');
    });

    it('legt eine Checkliste an und öffnet den Editor; Lesende sehen keine Anlage', async () => {
        const calls = stub({ ...base, 'POST /api/v1/catalog/checklists': { id: 'neu' } });
        const { w, router } = await mountPage(ChecklistsPage, MANAGE);
        await w.find('[data-test=create]').trigger('click');
        set(document.body.querySelector('input'), 'Sicherheitsprüfung');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-create]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toMatchObject({ name: 'Sicherheitsprüfung', kind: 'maintenance', device_type_id: 't1', content_language: 'de' });
        expect(router.currentRoute.value.params.id).toBe('neu');
        w.unmount();
        stub(base);
        const ro = await mountPage(ChecklistsPage, ['catalog.view']);
        expect(ro.w.find('[data-test=create]').exists()).toBe(false);
    });
});

describe('Checklisten: Editor', () => {
    const base = (v = ver(), l = list()) => ({ 'GET /api/v1/catalog/checklists/c1': l, [`GET /api/v1/catalog/checklist-versions/${v.id}`]: v });

    async function editor(handlers: Record<string, unknown>, perm = MANAGE, fail = {}) {
        const calls = stub(handlers, fail);
        const pinia = createPinia();
        setActivePinia(pinia);
        document.cookie = 'XSRF-TOKEN=abc';
        useAuthStore().user = me(perm);
        const router = createRouter({ history: createMemoryHistory(), routes: [
            { path: '/katalog/checklisten', name: 'checklists', component: { template: '<i/>' } },
            { path: '/katalog/checklisten/:id', name: 'checklist', component: ChecklistEditorPage },
            { path: '/katalog', name: 'catalog', component: { template: '<i/>' } },
            { path: '/katalog/typen', name: 'device-types', component: { template: '<i/>' } },
        ] });
        await router.push('/katalog/checklisten/c1');
        const w = mount(ChecklistEditorPage, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
        await flushPromises();
        return { w, calls, router };
    }

    it('zeigt Punkte eines Entwurfs bearbeitbar; Messwert mit Einheit, Soll und Quelle', async () => {
        const { w } = await editor(base());
        expect(w.findAll('[data-test=item]')).toHaveLength(2);
        expect(w.find('[data-test=measurement] [data-test=unit] input, [data-test=unit] input').exists()).toBe(true);
        expect((w.find('[data-test=source] input').element as HTMLInputElement).value).toBe('Anleitung 4.2');
        expect(w.find('[data-test=approve]').exists()).toBe(true);
    });

    it('speichert die Punkte als vollständige Liste in der neuen Reihenfolge', async () => {
        const { w, calls } = await editor({ ...base(), 'PUT /api/v1/catalog/checklist-versions/v1/items': ver() });
        expect((w.find('[data-test=save]').element as HTMLButtonElement).disabled).toBe(true);
        await w.findAll('[data-test=down]')[0].trigger('click');
        await w.find('[data-test=add]').trigger('click');
        await w.find('[data-test=save]').trigger('click');
        await flushPromises();
        const put = calls.find((c) => c.method === 'PUT')!;
        expect(put.body.items.map((i: any) => i.key)).toEqual(['druck', 'sicht', 'punkt_3']);
        expect(put.body.items[0]).toMatchObject({ type: 'measurement', unit: 'bar', target_nominal: 6, target_min: 5.5, target_max: 6.5, source_kind: 'manufacturer' });
        expect(put.body.items[1].unit).toBeNull();
    });

    it('zeigt Fehler des Servers am Punkt', async () => {
        const { w } = await editor({ ...base(), }, MANAGE, { 'PUT /api/v1/catalog/checklist-versions/v1/items': { status: 422, body: { message: 'x', errors: { 'items.1.unit': ['Ein Messwert braucht eine Einheit.'] } } } });
        await w.findAll('[data-test=label] input')[0].setValue('Sicht neu');
        await w.find('[data-test=save]').trigger('click');
        await flushPromises();
        expect(w.findAll('[data-test=item]')[1].text()).toContain('Ein Messwert braucht eine Einheit.');
    });

    it('Vorschau zeigt Sollwert, Bereich und Quelle wie in der Durchführung', async () => {
        const { w } = await editor(base());
        await w.find('[data-test=toggle-preview]').trigger('click');
        expect(w.findAll('[data-test=preview-item]')).toHaveLength(2);
        expect(w.find('[data-test=target]').text()).toContain('6 bar (5.5 – 6.5 bar)');
        expect(w.find('[data-test=target]').text()).toContain('Anleitung 4.2');
        expect(w.find('[data-test=item]').exists()).toBe(false);
    });

    it('gibt frei und lädt die freigegebene Version schreibgeschützt', async () => {
        let approved = false;
        const { w, calls } = await editor({
            'GET /api/v1/catalog/checklists/c1': () => list([{ id: 'v1', version: 1, status: approved ? 'approved' : 'draft' }]),
            'GET /api/v1/catalog/checklist-versions/v1': () => ver(approved ? { status: 'approved', usable: true, approved_by: 'U' } : {}),
            'POST /api/v1/catalog/checklist-versions/v1/approve': () => { approved = true; return {}; },
        });
        await w.find('[data-test=approve]').trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.method === 'POST' && c.url.endsWith('/approve'))).toBe(true);
        expect(w.find('[data-test=readonly]').exists()).toBe(true);
        expect(w.find('[data-test=approve]').exists()).toBe(false);
        expect(w.find('[data-test=add]').exists()).toBe(false);
        expect(w.find('[data-test=remove]').exists()).toBe(false);
        expect(w.findAll('[data-test=label] input').every((i) => (i.element as HTMLInputElement).disabled)).toBe(true);
        expect(w.find('[data-test=derive]').exists()).toBe(true);
        expect(w.find('[data-test=withdraw]').exists()).toBe(true);
    });

    it('leitet eine neue Version ab und wechselt in deren Entwurf', async () => {
        let derived = false;
        const approvedV = ver({ status: 'approved', usable: true, approved_by: 'U' });
        const { w, calls } = await editor({
            'GET /api/v1/catalog/checklists/c1': () => list(derived ? [{ id: 'v1', version: 1, status: 'approved' }, { id: 'v2', version: 2, status: 'draft' }] : [{ id: 'v1', version: 1, status: 'approved' }]),
            'GET /api/v1/catalog/checklist-versions/v1': approvedV,
            'GET /api/v1/catalog/checklist-versions/v2': ver({ id: 'v2', version: 2 }),
            'POST /api/v1/catalog/checklists/c1/versions': () => { derived = true; return { id: 'v2' }; },
        });
        await w.find('[data-test=derive]').trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.method === 'POST' && c.url === '/api/v1/catalog/checklists/c1/versions')).toBe(true);
        expect(w.find('[data-test=version-2]').exists()).toBe(true);
        expect(w.find('[data-test=approve]').exists()).toBe(true);
        expect(w.find('[data-test=derive]').exists()).toBe(false);
    });

    it('ohne Pflegerecht gibt es keine Aktionen zum Ändern', async () => {
        const { w } = await editor(base(), ['catalog.view']);
        for (const t of ['save', 'approve', 'add', 'remove', 'derive', 'withdraw', 'discard']) expect(w.find(`[data-test=${t}]`).exists(), t).toBe(false);
        expect(w.find('[data-test=toggle-preview]').exists()).toBe(true);
    });
});

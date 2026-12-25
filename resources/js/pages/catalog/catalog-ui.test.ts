import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import CategoriesPage from './CategoriesPage.vue';
import ManufacturersPage from './ManufacturersPage.vue';
import ModelDetailPage from './ModelDetailPage.vue';
import ModelsPage from './ModelsPage.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const MANAGE = ['catalog.view', 'catalog.manage'];
const model = (over: Record<string, unknown> = {}) => ({ id: 'm1', name: 'Alpha', manufacturer_id: 'h1', device_type_id: 't1', article_number: null, is_global: false, editable: true, variants: [], revisions: [{ id: 'r1', revision: 1, status: 'draft' }], ...over });
const revision = (over: Record<string, unknown> = {}) => ({ id: 'r1', revision: 1, status: 'draft', device_type_version_id: null, valid_from: null, valid_until: null, serial_from: null, serial_to: null, scope_note: null, technical_data: {}, source: null, notes: null, approved_by: null, documents: [], ...over });
const lists = { 'GET /api/v1/catalog/manufacturers': [{ id: 'h1', name: 'Hersteller Eins', country: 'DE', website: null, is_global: false, editable: true }, { id: 'h2', name: 'Globalwerk', country: null, website: null, is_global: true, editable: false }], 'GET /api/v1/catalog/device-types': [{ id: 't1', name: 'Laser' }] };

function stub(handlers: Record<string, unknown>) {
    const calls: { method: string; url: string; body?: any }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const h = handlers[`${method} ${url}`];
        return { status: 200, ok: true, json: async () => ({ data: h ?? {} }) } as Response;
    }));
    return calls;
}
async function mountPage(component: any, permissions: string[], path = '/') {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions);
    const stubC = { template: '<i/>' };
    const router = createRouter({ history: createMemoryHistory(), routes: [
        { path: '/', name: 'dashboard', component: stubC }, { path: '/katalog', name: 'catalog', component: stubC }, { path: '/katalog/modelle/:id', name: 'catalog-model', component: stubC },
        { path: '/katalog/hersteller', name: 'catalog-manufacturers', component: stubC }, { path: '/katalog/kategorien', name: 'catalog-categories', component: stubC }, { path: '/katalog/typen', name: 'device-types', component: stubC },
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

describe('Katalog: Modelle', () => {
    const base = { ...lists, 'GET /api/v1/catalog/models': [model(), model({ id: 'm2', name: 'Globales Modell', manufacturer_id: 'h2', is_global: true, editable: false, revisions: [{ id: 'g', revision: 2, status: 'approved' }] })] };

    it('listet Modelle mit Kennzeichnung und Stand', async () => {
        stub(base);
        const { w } = await mountPage(ModelsPage, MANAGE);
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(w.text()).toContain('Global');
        expect(w.text()).toContain('r2 · Freigegeben');
        expect(w.text()).toContain('Hersteller Eins');
    });

    it('sucht mit Suchbegriff und Herstellerfilter am Server', async () => {
        vi.useFakeTimers();
        const calls = stub(base);
        const { w } = await mountPage(ModelsPage, MANAGE);
        set(w.find('[data-test=search] input').element, 'alp');
        await vi.advanceTimersByTimeAsync(300);
        vi.useRealTimers();
        expect(calls.some((c) => c.url === '/api/v1/catalog/models?q=alp')).toBe(true);
    });

    it('legt ein Modell an und öffnet es', async () => {
        const calls = stub({ ...base, 'POST /api/v1/catalog/models': { id: 'new' } });
        const { w, router } = await mountPage(ModelsPage, MANAGE);
        await click(w.find('[data-test=create]').element);
        set(document.body.querySelector('[data-test=name] input'), 'Neu');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-create]'));
        const post = calls.find((c) => c.method === 'POST')!;
        expect(post.body).toMatchObject({ name: 'Neu', manufacturer_id: 'h1', device_type_id: 't1' });
        expect(router.currentRoute.value.name).toBe('catalog-model');
    });

    it('leitet die Kopie eines globalen Modells ab', async () => {
        const calls = stub({ ...base, 'POST /api/v1/catalog/models/m2/copy': { id: 'c1' } });
        const { w } = await mountPage(ModelsPage, MANAGE);
        await click(w.findAll('tbody tr')[1].find('[data-test=copy]').element);
        expect(calls.some((c) => c.method === 'POST' && c.url.endsWith('/m2/copy'))).toBe(true);
    });

    it('lesende Rolle sieht keine Schreibaktionen', async () => {
        stub(base);
        const { w } = await mountPage(ModelsPage, ['catalog.view']);
        expect(w.find('[data-test=create]').exists()).toBe(false);
        expect(w.find('[data-test=copy]').exists()).toBe(false);
    });
});

describe('Katalog: Hersteller und Kategorien', () => {
    it('Hersteller: globale nur kopierbar, eigene bearbeitbar; Marken werden angezeigt', async () => {
        stub({ ...lists, 'GET /api/v1/catalog/brands': [{ id: 'b1', name: 'Marke X', manufacturer_id: 'h1', is_global: false, editable: true }] });
        const { w } = await mountPage(ManufacturersPage, MANAGE);
        const [own, global] = w.findAll('tbody tr');
        expect(own.text()).toContain('Marke X');
        expect(own.find('[data-test=edit]').exists()).toBe(true);
        expect(global.find('[data-test=edit]').exists()).toBe(false);
        expect(global.find('[data-test=copy]').exists()).toBe(true);
    });

    it('Hersteller: Suche filtert nach Marke', async () => {
        stub({ ...lists, 'GET /api/v1/catalog/brands': [{ id: 'b1', name: 'Marke X', manufacturer_id: 'h1', is_global: false, editable: true }] });
        const { w } = await mountPage(ManufacturersPage, MANAGE);
        set(w.find('[data-test=search] input').element, 'marke');
        await flushPromises();
        expect(w.findAll('tbody tr')).toHaveLength(1);
    });

    it('Hersteller: legt an', async () => {
        const calls = stub({ ...lists, 'GET /api/v1/catalog/brands': [] });
        const { w } = await mountPage(ManufacturersPage, MANAGE);
        await click(w.find('[data-test=create]').element);
        set(document.body.querySelector('[data-test=name] input'), 'Neu GmbH');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save]'));
        expect(calls.find((c) => c.method === 'POST')!.body).toMatchObject({ name: 'Neu GmbH', country: null });
    });

    it('Kategorien: globale sind schreibgeschützt', async () => {
        stub({ 'GET /api/v1/catalog/categories': [{ id: 'k1', name: 'Eigene', parent_id: null, is_global: false }, { id: 'k2', name: 'Globale', parent_id: 'k1', is_global: true }] });
        const { w } = await mountPage(CategoriesPage, MANAGE);
        const [own, global] = w.findAll('tbody tr');
        expect(own.find('[data-test=delete]').exists()).toBe(true);
        expect(global.find('[data-test=delete]').exists()).toBe(false);
        expect(global.text()).toContain('Eigene');
    });
});

describe('Katalog: Modelldetail', () => {
    const detail = (m = model(), r = revision()) => ({ 'GET /api/v1/catalog/models/m1': m, [`GET /api/v1/catalog/model-revisions/${r.id}`]: r });

    it('Entwurf: speichert Geltungsbereich und kann freigegeben werden', async () => {
        const calls = stub(detail());
        const { w } = await mountPage(ModelDetailPage, MANAGE, '/katalog/modelle/m1');
        await w.setProps({});
        expect(w.find('[data-test=status]').text()).toBe('Entwurf');
        set(w.find('[data-test=valid-from] input').element, '2024-01-01');
        await flushPromises();
        await click(w.find('[data-test=save-revision]').element);
        expect(calls.find((c) => c.method === 'PATCH')!.body).toMatchObject({ valid_from: '2024-01-01', valid_until: null });
        await click(w.find('[data-test=approve]').element);
        expect(calls.some((c) => c.url.endsWith('/model-revisions/r1/approve'))).toBe(true);
    });

    it('freigegebene Revision ist gesperrt; neue Revision kann abgeleitet werden', async () => {
        const calls = stub({ ...detail(model({ revisions: [{ id: 'r1', revision: 1, status: 'approved' }] }), revision({ status: 'approved', approved_by: 'Anna' })), 'POST /api/v1/catalog/models/m1/revisions': { id: 'r2' }, 'GET /api/v1/catalog/model-revisions/r2': revision({ id: 'r2', revision: 2 }) });
        const { w } = await mountPage(ModelDetailPage, MANAGE, '/katalog/modelle/m1');
        expect(w.find('[data-test=locked]').exists()).toBe(true);
        expect(w.find('[data-test=save-revision]').exists()).toBe(false);
        expect(w.find('fieldset').attributes('disabled')).toBeDefined();
        await click(w.find('[data-test=derive]').element);
        expect(calls.some((c) => c.method === 'POST' && c.url.endsWith('/m1/revisions'))).toBe(true);
    });

    it('globales Modell ist schreibgeschützt und kopierbar', async () => {
        stub(detail(model({ is_global: true, editable: false })));
        const { w } = await mountPage(ModelDetailPage, MANAGE, '/katalog/modelle/m1');
        expect(w.find('[data-test=save-revision]').exists()).toBe(false);
        expect(w.find('[data-test=add-variant]').exists()).toBe(false);
        expect(w.find('[data-test=copy]').exists()).toBe(true);
        expect(w.find('[data-test=approve]').exists()).toBe(false);
    });

    it('Varianten und Dokumente werden angelegt', async () => {
        const calls = stub({ ...detail(model({ variants: [{ id: 'v1', name: 'Pro', article_number: null }] }), revision({ documents: [{ id: 'd1', kind: 'manual', title: 'Handbuch', reference: 'H1', language: null, version_label: null }] })), 'POST /api/v1/catalog/models/m1/variants': {}, 'POST /api/v1/catalog/model-revisions/r1/documents': {} });
        const { w } = await mountPage(ModelDetailPage, MANAGE, '/katalog/modelle/m1');
        expect(w.find('[data-test=variants]').text()).toContain('Pro');
        expect(w.find('[data-test=documents]').text()).toContain('Bedienungsanleitung: Handbuch (H1)');
        set(w.find('[data-test=variant-name] input').element, 'Max');
        await flushPromises();
        await click(w.find('[data-test=add-variant]').element);
        expect(calls.find((c) => c.url.endsWith('/variants'))!.body).toMatchObject({ name: 'Max' });
        await click(w.find('[data-test=add-document]').element);
        set(document.body.querySelector('[data-test=doc-title] input'), 'Datenblatt');
        await flushPromises();
        await click(document.body.querySelector('[data-test=save-document]'));
        expect(calls.find((c) => c.url.endsWith('/documents'))!.body).toMatchObject({ kind: 'manual', title: 'Datenblatt' });
    });
});

import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import DeviceHandoverDialog from './DeviceHandoverDialog.vue';

const CATS = [
    { key: 'core', default: true, mandatory: true, count: 3 }, { key: 'components', default: true, mandatory: false, count: 1 },
    { key: 'manufacturer_documents', default: true, mandatory: false, count: 2 }, { key: 'service_documents', default: true, mandatory: false, count: 0 },
    { key: 'commercial', default: false, mandatory: false, count: 2 }, { key: 'personal', default: false, mandatory: false, count: 0 },
];
const ORGS = [{ id: 'o1', name: 'Kunde Alt' }, { id: 'o2', name: 'Kunde Neu' }];
const SITES = [{ id: 's1', name: 'Werk Alt', organization_id: 'o1' }, { id: 's2', name: 'Werk Neu', organization_id: 'o2' }];

let calls: { method: string; url: string; body?: any }[] = [];
let blockers: { key: string; count: number }[] = [];
let postResponse: { status: number; body: unknown } = { status: 201, body: { data: { id: 'h1' }, qr_token: 'x' } };
function stub() {
    calls = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const json = (data: unknown, status = 200) => ({ status, ok: status < 400, statusText: 'x', json: async () => data }) as Response;
        if (method === 'POST') return json(postResponse.body, postResponse.status);
        if (url === '/api/v1/organizations') return json({ data: ORGS });
        if (url === '/api/v1/sites') return json({ data: SITES });
        if (url === '/api/v1/devices/d1/handover') return json({ data: { categories: CATS, blockers } });
        if (url.endsWith('/rooms')) return json({ data: [{ id: 'r1', name: 'Halle 1' }] });
        if (url.endsWith('/departments')) return json({ data: [] });
        return json({ data: [] });
    }));
}
async function open() {
    setActivePinia(createPinia());
    document.cookie = 'XSRF-TOKEN=abc';
    const w = mount(DeviceHandoverDialog, { props: { open: false, deviceId: 'd1', deviceName: 'Laser 1', organizationId: 'o1' }, global: { plugins: [i18n] }, attachTo: document.body });
    await w.setProps({ open: true });
    await flushPromises();
    return w;
}
const q = (s: string) => document.querySelector(s) as HTMLElement | null;
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const choose = async (sel: string, v: string) => { const s = document.querySelector(`${sel} select`) as HTMLSelectElement; s.value = v; s.dispatchEvent(new Event('change')); await flushPromises(); };
async function toScope() {
    await choose('[data-test=ho-target]', 'o2');
    await choose('[data-test=ho-site]', 's2');
    await click(q('[data-test=ho-next]'));
}

beforeEach(() => { i18n.global.locale.value = 'de'; blockers = []; postResponse = { status: 201, body: { data: { id: 'h1' }, qr_token: 'x' } }; document.body.innerHTML = ''; stub(); });

describe('Übergabe-Assistent', () => {
    it('bietet nur andere Kunden an, verlangt den neuen Standort und lädt Räume dazu', async () => {
        await open();
        const opts = [...(q('[data-test=ho-target] select') as HTMLSelectElement).options].map((o) => o.text);
        expect(opts).toEqual(['Bitte wählen', 'Kunde Neu']);
        expect((q('[data-test=ho-next]') as HTMLButtonElement).disabled).toBe(true);
        await choose('[data-test=ho-target]', 'o2');
        expect([...(q('[data-test=ho-site] select') as HTMLSelectElement).options].map((o) => o.text)).toEqual(['Bitte wählen', 'Werk Neu']);
        expect((q('[data-test=ho-next]') as HTMLButtonElement).disabled).toBe(true);
        await choose('[data-test=ho-site]', 's2');
        expect(calls.some((c) => c.url === '/api/v1/sites/s2/rooms')).toBe(true);
        expect((q('[data-test=ho-next]') as HTMLButtonElement).disabled).toBe(false);
        expect(q('[data-test=ho-step]')!.textContent).toContain('Schritt 1 von 3');
    });

    it('stellt die Voreinstellung nach der Regel „technisch ja, kaufmännisch und personenbezogen nein“ ein', async () => {
        await open();
        await toScope();
        const checked = (k: string) => (q(`[data-test=ho-cat-${k}] input`) as HTMLInputElement).checked;
        expect(['core', 'components', 'manufacturer_documents', 'service_documents'].map(checked)).toEqual([true, true, true, true]);
        expect(['commercial', 'personal'].map(checked)).toEqual([false, false]);
        expect((q('[data-test=ho-cat-core] input') as HTMLInputElement).disabled).toBe(true);
        expect(q('[data-test=ho-categories]')!.textContent).toContain('Kaufmännisches (Kaufdatum, Rechnungen, Lieferscheine) (2)');
    });

    it('zeigt in der Zusammenfassung, was nicht übernommen wird, und verlangt die Bestätigung', async () => {
        await open();
        await toScope();
        await click(q('[data-test=ho-next]'));
        const warning = q('[data-test=ho-warning]')!.textContent!;
        expect(q('[data-test=ho-not-commercial]')).not.toBeNull();
        expect(q('[data-test=ho-not-personal]')).not.toBeNull();
        expect(q('[data-test=ho-not-components]')).toBeNull();
        expect(warning).toContain('nicht rückgängig');
        expect(warning).toContain('Archivkopie');
        expect(q('[data-test=ho-summary]')!.textContent).toContain('Kunde Neu');
        expect((q('[data-test=ho-submit]') as HTMLButtonElement).disabled).toBe(true);
        await click(q('[data-test=ho-confirm] input'));
        expect((q('[data-test=ho-submit]') as HTMLButtonElement).disabled).toBe(false);
    });

    it('sendet die Übergabe mit der gewählten Auswahl und zeigt den Hinweis zum neuen Etikett', async () => {
        const w = await open();
        await toScope();
        await click(q('[data-test=ho-cat-commercial] input'));
        await click(q('[data-test=ho-cat-components] input'));
        await click(q('[data-test=ho-next]'));
        await click(q('[data-test=ho-confirm] input'));
        await click(q('[data-test=ho-submit]'));
        const post = calls.find((c) => c.method === 'POST')!;
        expect(post.url).toBe('/api/v1/devices/d1/handover');
        expect(post.body).toMatchObject({ target_organization_id: 'o2', site_id: 's2', reason: 'sale', room_id: null, department_id: null, open_items: 'block', note: null });
        expect(post.body.categories).toEqual({ core: true, components: false, manufacturer_documents: true, service_documents: true, commercial: true, personal: false });
        expect(q('[data-test=ho-done]')!.textContent).toContain('Kunde Neu');
        expect(q('[data-test=ho-done]')!.textContent).toContain('neues Etikett');
        await click(q('[data-test=ho-close]'));
        expect(w.emitted('done')).toHaveLength(1);
    });

    it('blockiert bei offenen Vorgängen, bis sie mit übergeben werden', async () => {
        blockers = [{ key: 'service_requests', count: 2 }];
        await open();
        await toScope();
        expect(q('[data-test=ho-blockers]')!.textContent).toContain('2 ×');
        await click(q('[data-test=ho-next]'));
        await click(q('[data-test=ho-confirm] input'));
        expect((q('[data-test=ho-submit]') as HTMLButtonElement).disabled).toBe(true);
        await click(q('[data-test=ho-submit]'));
        expect(calls.some((c) => c.method === 'POST')).toBe(false);
        await click([...document.querySelectorAll('button')].find((b) => b.textContent === 'Zurück') ?? null);
        await choose('[data-test=ho-open]', 'transfer');
        await click(q('[data-test=ho-next]'));
        expect((q('[data-test=ho-submit]') as HTMLButtonElement).disabled).toBe(false);
        await click(q('[data-test=ho-submit]'));
        expect(calls.find((c) => c.method === 'POST')!.body.open_items).toBe('transfer');
    });

    it('geht bei Prüffehlern des Servers zum betroffenen Schritt zurück', async () => {
        postResponse = { status: 422, body: { message: 'x', errors: { site_id: ['Der Standort gehört nicht zum Zielkunden.'] } } };
        await open();
        await toScope();
        await click(q('[data-test=ho-next]'));
        await click(q('[data-test=ho-confirm] input'));
        await click(q('[data-test=ho-submit]'));
        expect(q('[data-test=ho-site]')).not.toBeNull();
        expect(document.body.textContent).toContain('Der Standort gehört nicht zum Zielkunden.');
    });

    it('meldet, wenn die Übergabedaten nicht geladen werden können', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => ({ status: 500, ok: false, statusText: 'x', json: async () => ({}) }) as Response));
        await open();
        expect(q('[data-test=ho-failed]')).not.toBeNull();
    });
});

import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import ImportPage from './ImportPage.vue';

const me = (): SessionUser => ({
    id: 'u1', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions: ['devices.import', 'devices.view'], support_access: null,
});
const run = (over: Record<string, unknown> = {}) => ({
    id: 'r1', original_name: 'bestand.csv', source_encoding: 'Windows-1252', delimiter: ';', columns: ['Bezeichnung', 'Seriennummer', 'Leistung (W)'],
    sample: [['Laser 1', 'SN-1', '12,5']], mapping: { name: 'Bezeichnung', serial_number: 'Seriennummer' }, status: 'uploaded', last_mode: null,
    total_rows: 2, processed: 0, created_count: 0, failed_count: 0, error_sample: [], has_report: false, error: null, ...over,
});
const TARGETS = [
    { key: 'name', field: false, required: true }, { key: 'serial_number', field: false, required: false }, { key: 'site', field: false, required: false },
    { key: 'field:leistung', field: true, label: 'Leistung (W)', required: true },
];

let calls: { method: string; url: string; body?: any }[] = [];
let responses: Record<string, unknown[]> = {};
function stubFetch() {
    calls = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        const key = `${method} ${url}`;
        if (url.endsWith('/report')) return { status: 200, ok: true, blob: async () => new Blob(['x']) } as unknown as Response;
        const queue = responses[key];
        const data = queue && queue.length > 1 ? queue.shift() : queue ? queue[0] : [];
        return { status: 200, ok: true, json: async () => ({ data }) } as Response;
    }));
}
class FakeXhr {
    static outcome: { status: number; body: unknown } = { status: 201, body: { data: run() } };
    static sent: FormData | null = null;
    upload: { onprogress: ((e: unknown) => void) | null } = { onprogress: null };
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;
    status = 0;
    responseText = '';
    statusText = '';
    open() {}
    setRequestHeader() {}
    send(fd: FormData) {
        FakeXhr.sent = fd;
        this.status = FakeXhr.outcome.status;
        this.responseText = JSON.stringify(FakeXhr.outcome.body);
        queueMicrotask(() => this.onload?.());
    }
}
async function mountPage() {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me();
    const stubC = { template: '<i/>' };
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/geraete', name: 'devices', component: stubC }, { path: '/geraete/import', name: 'device-import', component: stubC }] });
    await router.push('/geraete/import');
    const w = mount(ImportPage, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return { w, router };
}
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const choose = async (sel: string, v: string) => { const s = document.querySelector(`${sel} select`) as HTMLSelectElement; s.value = v; s.dispatchEvent(new Event('change')); await flushPromises(); };
async function toMapping() {
    await choose('[data-test=org]', 'o1');
    await choose('[data-test=type]', 't1');
    const input = document.querySelector('[data-test=file]') as HTMLInputElement;
    Object.defineProperty(input, 'files', { value: [new File(['x'], 'bestand.csv', { type: 'text/csv' })], configurable: true });
    input.dispatchEvent(new Event('change'));
    await flushPromises();
    await click(document.querySelector('[data-test=upload]'));
}

beforeEach(() => {
    i18n.global.locale.value = 'de';
    vi.stubGlobal('XMLHttpRequest', FakeXhr);
    FakeXhr.outcome = { status: 201, body: { data: run() } };
    responses = {
        'GET /api/v1/organizations': [[{ id: 'o1', name: 'Kunde Eins' }]], 'GET /api/v1/catalog/device-types': [[{ id: 't1', name: 'Laser' }]],
        'GET /api/v1/imports/r1/targets': [TARGETS], 'GET /api/v1/import-templates': [[{ id: 'tp1', name: 'Excel-Export Werk' }]],
    };
    stubFetch();
    URL.createObjectURL = vi.fn(() => 'blob:x');
    URL.revokeObjectURL = vi.fn();
});
afterEach(() => { vi.unstubAllGlobals(); vi.useRealTimers(); document.body.innerHTML = ''; });

describe('Import-Assistent', () => {
    it('beginnt mit der Dateiauswahl und verlangt Kunde, Typ und Datei', async () => {
        const { w } = await mountPage();
        expect(w.find('[data-test=step-file]').exists()).toBe(true);
        expect((document.querySelector('[data-test=upload]') as HTMLButtonElement).disabled).toBe(true);
        await choose('[data-test=org]', 'o1');
        await choose('[data-test=type]', 't1');
        expect((document.querySelector('[data-test=upload]') as HTMLButtonElement).disabled).toBe(true);
    });

    it('lädt hoch, zeigt Erkennung, Zielfelder und Vorschau', async () => {
        const { w } = await mountPage();
        await toMapping();
        expect(FakeXhr.sent!.get('organization_id')).toBe('o1');
        expect(FakeXhr.sent!.get('device_type_id')).toBe('t1');
        expect((FakeXhr.sent!.get('file') as File).name).toBe('bestand.csv');
        expect(w.get('[data-test=detected]').text()).toContain('2 Zeilen');
        expect(w.get('[data-test=detected]').text()).toContain('Windows-1252');
        expect(w.findAll('[data-test=mapping-table] tbody tr').length).toBe(4);
        expect(w.get('[data-test=mapping-table]').text()).toContain('Seriennummer');
        expect(w.get('[data-test=mapping-table]').text()).toContain('Leistung (W)');
        expect((document.querySelector('[data-test="map-name"] select') as HTMLSelectElement).value).toBe('Bezeichnung');
        expect(w.get('[data-test=sample]').text()).toContain('Laser 1');
    });

    it('zeigt Fehler der Dateiprüfung und bleibt im ersten Schritt', async () => {
        FakeXhr.outcome = { status: 422, body: { message: 'x', errors: { file: ['Das ist keine CSV-Datei.'] } } };
        const { w } = await mountPage();
        await toMapping();
        expect(w.find('[data-test=file-error]').text()).toContain('keine CSV-Datei');
        expect(w.find('[data-test=step-file]').exists()).toBe(true);
    });

    it('verlangt die Bezeichnung, verhindert doppelte Spalten und sendet nur belegte Zuordnungen', async () => {
        const { w } = await mountPage();
        await toMapping();
        await choose('[data-test="map-name"]', '');
        expect((document.querySelector('[data-test=to-dry]') as HTMLButtonElement).disabled).toBe(true);
        await choose('[data-test="map-name"]', 'Bezeichnung');
        await choose('[data-test="map-site"]', 'Bezeichnung');
        expect(w.find('[data-test=dup]').exists()).toBe(true);
        expect((document.querySelector('[data-test=to-dry]') as HTMLButtonElement).disabled).toBe(true);
        await choose('[data-test="map-site"]', '');
        await choose('[data-test="map-field:leistung"]', 'Leistung (W)');
        const input = document.querySelector('[data-test=save-as] input') as HTMLInputElement;
        input.value = 'Meine Vorlage';
        input.dispatchEvent(new Event('input'));
        await flushPromises();
        responses['PUT /api/v1/imports/r1/mapping'] = [run()];
        await click(document.querySelector('[data-test=to-dry]'));
        const put = calls.find((c) => c.method === 'PUT')!;
        expect(put.body).toEqual({ mapping: { name: 'Bezeichnung', serial_number: 'Seriennummer', 'field:leistung': 'Leistung (W)' }, save_as: 'Meine Vorlage' });
        expect(w.find('[data-test=step-dry]').exists()).toBe(true);
    });

    it('übernimmt eine gespeicherte Vorlage', async () => {
        const { w } = await mountPage();
        await toMapping();
        responses['PUT /api/v1/imports/r1/mapping'] = [run({ mapping: { name: 'Bezeichnung', 'field:leistung': 'Leistung (W)' } })];
        await choose('[data-test=template]', 'tp1');
        await click(document.querySelector('[data-test=apply-template]'));
        expect(calls.find((c) => c.method === 'PUT')!.body).toEqual({ template_id: 'tp1' });
        expect((document.querySelector('[data-test="map-field:leistung"] select') as HTMLSelectElement).value).toBe('Leistung (W)');
        expect(w.find('[data-test=mapping-table]').exists()).toBe(true);
    });

    it('führt den Probelauf mit Fortschritt aus und bietet Fehlerbericht und Fehlerliste', async () => {
        vi.useFakeTimers();
        const { w } = await mountPage();
        await toMapping();
        responses['PUT /api/v1/imports/r1/mapping'] = [run()];
        await click(document.querySelector('[data-test=to-dry]'));
        responses['POST /api/v1/imports/r1/run'] = [run({ status: 'running', processed: 1, last_mode: 'dry' })];
        responses['GET /api/v1/imports/r1'] = [run({ status: 'dry_run_done', last_mode: 'dry', processed: 2, created_count: 1, failed_count: 1, has_report: true, error_sample: [{ line: 3, messages: ['Die Bezeichnung fehlt.'] }] })];
        await click(document.querySelector('[data-test=start-dry]'));
        expect(calls.find((c) => c.method === 'POST' && c.url.endsWith('/run'))!.body).toEqual({ dry_run: true });
        expect(w.get('[data-test=running]').text()).toContain('1 von 2 Zeilen');
        expect(document.querySelector('[role=progressbar][aria-valuenow="50"]')).not.toBeNull();
        await vi.advanceTimersByTimeAsync(1600);
        await flushPromises();
        expect(w.find('[data-test=running]').exists()).toBe(false);
        expect(w.get('[data-test=result]').text()).toContain('Probelauf: 1 Zeilen in Ordnung, 1 mit Fehlern');
        expect(w.get('[data-test=errors]').text()).toContain('Zeile 3: Die Bezeichnung fehlt.');
        await click(w.get('[data-test=report]').element);
        expect(calls.some((c) => c.url === '/api/v1/imports/r1/report')).toBe(true);
        expect(URL.createObjectURL).toHaveBeenCalled();
    });

    it('verlangt vor dem echten Import eine Bestätigung und zeigt das Ergebnis', async () => {
        const { w } = await mountPage();
        await toMapping();
        responses['PUT /api/v1/imports/r1/mapping'] = [run({ status: 'dry_run_done', last_mode: 'dry' })];
        await click(document.querySelector('[data-test=to-dry]'));
        await click(document.querySelector('[data-test=to-run]'));
        expect(w.find('[data-test=step-run]').exists()).toBe(true);
        expect((document.querySelector('[data-test=start-run]') as HTMLButtonElement).disabled).toBe(true);
        await click(document.querySelector('[data-test=confirm]'));
        responses['POST /api/v1/imports/r1/run'] = [run({ status: 'done', last_mode: 'real', processed: 2, created_count: 2, failed_count: 0 })];
        await click(document.querySelector('[data-test=start-run]'));
        expect(calls.find((c) => c.method === 'POST' && c.url.endsWith('/run'))!.body).toEqual({ dry_run: false });
        expect(w.get('[data-test=result]').text()).toContain('2 Geräte angelegt');
        expect(w.find('[data-test=to-devices]').exists()).toBe(true);
        expect(w.find('[data-test=start-run]').exists()).toBe(false);
    });

    it('bricht einen laufenden Import ab und zeigt den Stand', async () => {
        vi.useFakeTimers();
        const { w } = await mountPage();
        await toMapping();
        responses['PUT /api/v1/imports/r1/mapping'] = [run({ status: 'dry_run_done', last_mode: 'dry' })];
        await click(document.querySelector('[data-test=to-dry]'));
        responses['POST /api/v1/imports/r1/run'] = [run({ status: 'running', processed: 25, last_mode: 'dry' })];
        await click(document.querySelector('[data-test=start-dry]'));
        responses['POST /api/v1/imports/r1/cancel'] = [run({ status: 'cancelled', processed: 25, last_mode: 'dry' })];
        await click(w.get('[data-test=cancel]').element);
        expect(w.get('[data-test=stopped]').text()).toContain('Abgebrochen nach 25 Zeilen');
        const before = calls.length;
        await vi.advanceTimersByTimeAsync(5000);
        expect(calls.length).toBe(before);
    });

    it('meldet einen gescheiterten Lauf', async () => {
        const { w } = await mountPage();
        await toMapping();
        responses['PUT /api/v1/imports/r1/mapping'] = [run()];
        await click(document.querySelector('[data-test=to-dry]'));
        responses['POST /api/v1/imports/r1/run'] = [run({ status: 'failed', last_mode: 'dry', error: 'Der Import wurde wegen eines Fehlers abgebrochen.' })];
        await click(document.querySelector('[data-test=start-dry]'));
        expect(w.get('[data-test=stopped]').text()).toContain('wegen eines Fehlers abgebrochen');
        expect(useToastStore().items.length).toBe(0);
    });
});

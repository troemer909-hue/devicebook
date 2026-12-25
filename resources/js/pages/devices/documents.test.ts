import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import { useToastStore } from '../../stores/toast';
import DeviceDocuments from './DeviceDocuments.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u1', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const ver = (over: Record<string, unknown> = {}) => ({
    id: 'v1', version_no: 1, original_name: 'anleitung.pdf', mime: 'application/pdf', size: 2048, scan_status: 'clean', scan_detail: null, downloadable: true, previewable: true, note: null,
    uploaded_by_name: 'Ute', created_at: '2026-03-01T10:00:00Z', ...over,
});
const doc = (over: Record<string, unknown> = {}) => ({
    id: 'doc1', title: 'Bedienungsanleitung', document_type: 'manual', visibility: 'internal', created_at: '2026-03-01T10:00:00Z', current_version: ver(), pending_version: null, versions: [ver()], ...over,
});

let docs: unknown[] = [];
let calls: { method: string; url: string }[] = [];
function stubFetch(status: Record<string, number> = {}) {
    calls = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url });
        const st = status[`${method} ${url}`] ?? 200;
        if (url.includes('/download')) {
            return st === 200 ? ({ status: 200, ok: true, blob: async () => new Blob(['x']) } as unknown as Response) : ({ status: st, ok: false, statusText: 'x', json: async () => ({ message: 'gesperrt' }) } as unknown as Response);
        }
        return { status: st, ok: st < 400, json: async () => ({ data: docs }) } as Response;
    }));
}
class FakeXhr {
    static last: FakeXhr | null = null;
    static outcome: { status: number; body: unknown } = { status: 201, body: { data: {} } };
    upload: { onprogress: ((e: unknown) => void) | null } = { onprogress: null };
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;
    status = 0;
    responseText = '';
    statusText = '';
    sent: FormData | null = null;
    url = '';
    open(_m: string, url: string) { this.url = url; FakeXhr.last = this; }
    setRequestHeader() {}
    send(fd: FormData) {
        this.sent = fd;
        this.upload.onprogress?.({ lengthComputable: true, loaded: 50, total: 100 });
        this.status = FakeXhr.outcome.status;
        this.responseText = JSON.stringify(FakeXhr.outcome.body);
        queueMicrotask(() => this.onload?.());
    }
}

async function mountDocs(permissions: string[], editable = true) {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions);
    const w = mount(DeviceDocuments, { props: { deviceId: 'd1', editable }, global: { plugins: [pinia, i18n] }, attachTo: document.body });
    await flushPromises();
    return w;
}
const click = async (el: Element | null) => { (el as HTMLElement).click(); await flushPromises(); };
const set = async (el: Element | null, v: string) => { const i = el as HTMLInputElement; i.value = v; i.dispatchEvent(new Event('input')); i.dispatchEvent(new Event('change')); await flushPromises(); };
function pickFile(name = 'neu.pdf') {
    const input = document.querySelector('[data-test=doc-file]') as HTMLInputElement;
    const file = new File(['%PDF'], name, { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    input.dispatchEvent(new Event('change'));
    return flushPromises();
}
const MANAGE = ['devices.view', 'documents.view', 'documents.manage', 'content.view_internal'];

beforeEach(() => {
    i18n.global.locale.value = 'de';
    docs = [doc()];
    vi.stubGlobal('XMLHttpRequest', FakeXhr);
    FakeXhr.outcome = { status: 201, body: { data: {} } };
    URL.createObjectURL = vi.fn(() => 'blob:x');
    URL.revokeObjectURL = vi.fn();
});
afterEach(() => { vi.unstubAllGlobals(); vi.useRealTimers(); document.body.innerHTML = ''; });

describe('Dokumente in der Geräteakte', () => {
    it('listet Dokumente mit Art, Sichtbarkeit und aktueller Fassung', async () => {
        stubFetch();
        const w = await mountDocs(MANAGE);
        expect(calls[0].url).toBe('/api/v1/documents?device_id=d1');
        const t = w.get('[data-test=doc-list]').text();
        expect(t).toContain('Bedienungsanleitung');
        expect(t).toContain('Anleitung');
        expect(t).toContain('Intern');
        expect(t).toContain('anleitung.pdf');
        expect(t).toContain('Fassung 1');
    });

    it('zeigt Kunden ohne interne Rechte weder Sichtbarkeit noch Upload', async () => {
        stubFetch();
        const w = await mountDocs(['devices.view', 'documents.view'], false);
        expect(w.find('[data-test=doc-new]').exists()).toBe(false);
        expect(w.find('[data-test=doc-version]').exists()).toBe(false);
        expect(w.get('[data-test=doc-list]').text()).not.toContain('Intern');
    });

    it('zeigt einen Leerzustand und einen Ladefehler mit Wiederholung', async () => {
        docs = [];
        stubFetch();
        expect((await mountDocs(MANAGE)).find('[data-test=doc-empty]').exists()).toBe(true);
        document.body.innerHTML = '';
        stubFetch({ 'GET /api/v1/documents?device_id=d1': 500 });
        const w = await mountDocs(MANAGE);
        expect(w.find('[role=alert]').text()).toContain('konnten nicht geladen werden');
    });

    it('lädt über die berechtigte Route herunter und meldet gesperrte Dateien', async () => {
        stubFetch();
        const w = await mountDocs(MANAGE);
        await click(w.get('[data-test=doc-download]').element);
        expect(calls.some((c) => c.url === '/api/v1/document-versions/v1/download')).toBe(true);
        expect(URL.createObjectURL).toHaveBeenCalled();
        stubFetch({ 'GET /api/v1/document-versions/v1/download': 423 });
        await click(w.get('[data-test=doc-refresh]').element);
        await click(w.get('[data-test=doc-download]').element);
        expect(useToastStore().items.some((x: { message: string }) => x.message.includes('noch geprüft'))).toBe(true);
    });

    it('öffnet Bilder in der Vorschau über die Inline-Route', async () => {
        docs = [doc({ current_version: ver({ id: 'v9', mime: 'image/png', original_name: 'foto.png' }), versions: [ver({ id: 'v9', mime: 'image/png' })] })];
        stubFetch();
        const w = await mountDocs(MANAGE);
        await click(w.get('[data-test=doc-preview]').element);
        expect(calls.some((c) => c.url === '/api/v1/document-versions/v9/download?inline=1')).toBe(true);
        expect(document.querySelector('[data-test=doc-image]')?.getAttribute('src')).toBe('blob:x');
    });

    it('lädt ein neues Dokument mit Fortschritt hoch und lädt die Liste neu', async () => {
        stubFetch();
        const w = await mountDocs(MANAGE);
        await click(w.get('[data-test=doc-new]').element);
        expect((document.querySelector('[data-test=doc-submit]') as HTMLButtonElement).disabled).toBe(true);
        await pickFile('prüfbericht.pdf');
        expect((document.querySelector('[data-test=doc-title] input') as HTMLInputElement).value).toBe('prüfbericht');
        await set(document.querySelector('[data-test=doc-note] input'), 'Erstprüfung');
        await click(document.querySelector('[data-test=doc-submit]'));
        const xhr = FakeXhr.last!;
        expect(xhr.url).toBe('/api/v1/documents');
        expect(xhr.sent!.get('device_id')).toBe('d1');
        expect(xhr.sent!.get('title')).toBe('prüfbericht');
        expect(xhr.sent!.get('visibility')).toBe('internal');
        expect((xhr.sent!.get('file') as File).name).toBe('prüfbericht.pdf');
        expect(xhr.sent!.get('note')).toBe('Erstprüfung');
        expect(document.querySelector('[data-test=doc-file]')).toBeNull(); // Dialog geschlossen
        expect(calls.filter((c) => c.method === 'GET').length).toBe(2); // Liste neu geladen
    });

    it('zeigt den Fehler der Inhaltsprüfung am Dateifeld und lässt den Dialog offen', async () => {
        stubFetch();
        FakeXhr.outcome = { status: 422, body: { message: 'x', errors: { file: ['Dieser Dateityp ist nicht erlaubt.'] } } };
        const w = await mountDocs(MANAGE);
        await click(w.get('[data-test=doc-new]').element);
        await pickFile('virus.pdf');
        await click(document.querySelector('[data-test=doc-submit]'));
        expect(document.querySelector('[data-test=doc-file-error]')?.textContent).toContain('nicht erlaubt');
        expect(document.querySelector('[data-test=doc-file]')).not.toBeNull();
    });

    it('meldet Übertragungsfehler und lädt neue Fassungen zum vorhandenen Dokument hoch', async () => {
        stubFetch();
        const w = await mountDocs(MANAGE);
        await click(w.get('[data-test=doc-version]').element);
        expect(document.querySelector('[data-test=doc-title]')).toBeNull(); // nur Datei und Anmerkung
        await pickFile();
        FakeXhr.outcome = { status: 500, body: {} };
        await click(document.querySelector('[data-test=doc-submit]'));
        expect(useToastStore().items.some((x: { message: string }) => x.message.includes('Hochladen ist fehlgeschlagen'))).toBe(true);
        FakeXhr.outcome = { status: 201, body: {} };
        await click(document.querySelector('[data-test=doc-submit]'));
        expect(FakeXhr.last!.url).toBe('/api/v1/document-versions');
        expect(FakeXhr.last!.sent!.get('document_id')).toBe('doc1');
    });

    it('zeigt Prüfstatus, Befund und die Fassungsliste', async () => {
        docs = [doc({
            pending_version: ver({ id: 'v3', version_no: 3, scan_status: 'infected', downloadable: false, original_name: 'böse.txt' }),
            versions: [ver({ id: 'v3', version_no: 3, scan_status: 'infected', downloadable: false }), ver({ id: 'v2', version_no: 2, note: 'Neue Ausgabe' }), ver()],
        })];
        stubFetch();
        const w = await mountDocs(MANAGE);
        expect(w.get('[data-test=doc-pending]').text()).toContain('Gesperrt');
        expect(w.get('[data-test=doc-pending]').text()).toContain('Sicherheitsprüfung gesperrt');
        await click(w.get('[data-test=doc-versions]').element);
        const list = w.get('[data-test=doc-version-list]').text();
        expect(list).toContain('Fassung 3');
        expect(list).toContain('Neue Ausgabe');
        expect(w.findAll('[data-test=doc-version-list] button').length).toBe(2); // gesperrte Fassung ohne Download
    });

    it('lädt offene Prüfungen automatisch nach und beendet das Nachladen bei Abschluss', async () => {
        vi.useFakeTimers();
        docs = [doc({ current_version: null, pending_version: ver({ scan_status: 'pending', downloadable: false }), versions: [ver({ scan_status: 'pending', downloadable: false })] })];
        stubFetch();
        const w = await mountDocs(MANAGE);
        expect(w.get('[data-test=doc-pending]').text()).toContain('Wird geprüft');
        docs = [doc()];
        await vi.advanceTimersByTimeAsync(4100);
        await flushPromises();
        expect(w.find('[data-test=doc-pending]').exists()).toBe(false);
        const n = calls.length;
        await vi.advanceTimersByTimeAsync(20000);
        expect(calls.length).toBe(n);
    });

    it('bearbeitet Titel, Art und Sichtbarkeit', async () => {
        const sent: unknown[] = [];
        stubFetch();
        const orig = globalThis.fetch as unknown as (u: string, i?: RequestInit) => Promise<Response>;
        vi.stubGlobal('fetch', vi.fn(async (u: string, i?: RequestInit) => { if (i?.method === 'PATCH') sent.push(JSON.parse(String(i.body))); return orig(u, i); }));
        const w = await mountDocs(MANAGE);
        await click(w.get('[data-test=doc-edit]').element);
        await set(document.querySelector('[data-test=doc-title] input'), 'Neuer Titel');
        await click(document.querySelector('[data-test=doc-submit]'));
        expect(sent[0]).toMatchObject({ title: 'Neuer Titel', document_type: 'manual', visibility: 'internal' });
    });
});

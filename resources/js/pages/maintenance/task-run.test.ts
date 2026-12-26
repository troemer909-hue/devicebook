import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../../i18n';
import { useAuthStore, type SessionUser } from '../../stores/auth';
import TaskRunPage from './TaskRunPage.vue';

const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
const PERFORM = ['maintenance.view', 'maintenance.perform'];
const item = (over: Record<string, unknown> = {}) => ({ key: 'sicht', type: 'yes_no', label: 'Sichtprüfung', help_text: null, required: true, unit: null, target_nominal: null, target_min: null, target_max: null, source_kind: null, source_text: null, ...over });
const druck = item({ key: 'druck', type: 'measurement', label: 'Betriebsdruck', unit: 'bar', target_min: 5.5, target_max: 6.5, source_kind: 'manufacturer', source_text: 'Anleitung 4.2', required: false });
const task = (over: Record<string, unknown> = {}) => ({ id: 't1', kind: 'maintenance', title: 'Jahreswartung', status: 'open', due_on: '2027-03-01', device_id: 'd1', overdue: false, completed_on: null, result: null, has_deviations: false, instrument_warnings: 0, block_recommended: false, checklist_items: [item(), druck], ...over });

function stub(t: unknown, post: { status: number; body?: unknown } | 'network' = { status: 200, body: { data: task({ status: 'done', completed_on: '2027-02-01' }) } }) {
    const calls: { method: string; url: string; body?: any }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        calls.push({ method, url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
        if (method === 'GET') return { status: 200, ok: true, json: async () => ({ data: t }) } as Response;
        if (post === 'network') throw new TypeError('Failed to fetch');
        return { status: post.status, ok: post.status < 400, statusText: 'x', json: async () => post.body ?? {} } as Response;
    }));
    return calls;
}
async function mountPage(permissions = PERFORM) {
    const pinia = createPinia();
    setActivePinia(pinia);
    document.cookie = 'XSRF-TOKEN=abc';
    useAuthStore().user = me(permissions);
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/aufgaben/:id', name: 'task', component: TaskRunPage }] });
    await router.push('/aufgaben/t1');
    const w = mount(TaskRunPage, { global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return w;
}
const click = async (sel: string) => { (document.body.querySelector(sel) as HTMLElement).click(); await flushPromises(); };
const set = async (sel: string, v: string) => { const el = document.body.querySelector(sel) as HTMLInputElement; el.value = v; el.dispatchEvent(new Event('input')); el.dispatchEvent(new Event('change')); await flushPromises(); };

beforeEach(() => { i18n.global.locale.value = 'de'; localStorage.clear(); });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Wartung/Prüfung durchführen', () => {
    it('führt Schritt für Schritt durch die Checkliste; Pflichtpunkt blockiert „Weiter“', async () => {
        stub(task());
        await mountPage();
        expect(document.body.textContent).toContain('Schritt 1 von 2');
        expect((document.body.querySelector('[data-test=next]') as HTMLButtonElement).disabled).toBe(true);
        await click('[data-test=yes]');
        expect((document.body.querySelector('[data-test=next]') as HTMLButtonElement).disabled).toBe(false);
        await click('[data-test=next]');
        expect(document.body.textContent).toContain('Schritt 2 von 2');
        expect(document.body.querySelector('[data-test=target]')?.textContent).toContain('5.5 – 6.5 bar');
        expect(document.body.querySelector('[data-test=target]')?.textContent).toContain('Anleitung 4.2');
    });

    it('zeigt Abweichungen und schließt mit Zusammenfassung ab', async () => {
        const calls = stub(task());
        await mountPage();
        await click('[data-test=yes]');
        await click('[data-test=next]');
        await set('[data-test=measure] input', '7.2');
        expect(document.body.querySelector('[data-test=out-of-range]')).not.toBeNull();
        await click('[data-test=next]');
        expect(document.body.querySelector('[data-test=summary]')).not.toBeNull();
        expect(document.body.querySelector('[data-test=deviations]')?.textContent).toContain('1 Wert');
        await click('[data-test=submit]');
        const post = calls.find((c) => c.method === 'POST')!;
        expect(post.url).toBe('/api/v1/maintenance-tasks/t1/complete');
        expect(post.body.results).toEqual({ sicht: true, druck: 7.2 });
        expect(document.body.querySelector('[data-test=finished]')).not.toBeNull();
        expect(localStorage.length).toBe(0);
    });

    it('Entwurf geht bei Verbindungsabbruch nicht verloren und wird wiederhergestellt', async () => {
        stub(task(), 'network');
        const w = await mountPage();
        await click('[data-test=yes]');
        await click('[data-test=next]');
        await set('[data-test=measure] input', '6');
        await click('[data-test=next]');
        await click('[data-test=submit]');
        expect(document.body.querySelector('[data-test=offline]')).not.toBeNull();
        expect(document.body.querySelector('[data-test=summary]')).not.toBeNull();
        expect(localStorage.getItem('devicebook.draft.task.t1')).toContain('"druck":6');
        w.unmount();
        document.body.innerHTML = '';
        // Neuladen der Seite: Eingaben sind wieder da
        stub(task());
        await mountPage();
        expect(document.body.querySelector('[data-test=restored]')).not.toBeNull();
        expect(document.body.textContent).toContain('6 bar');
    });

    it('Entwurf lässt sich verwerfen', async () => {
        localStorage.setItem('devicebook.draft.task.t1', JSON.stringify({ results: { sicht: true }, step: 1, note: '', completedOn: '2027-02-01', result: '', findings: [], blockDevice: false }));
        stub(task());
        await mountPage();
        expect(document.body.textContent).toContain('Schritt 2 von 2');
        await click('[data-test=discard-draft]');
        expect(document.body.textContent).toContain('Schritt 1 von 2');
    });

    it('zeigt Serverfehler (422) am Abschluss', async () => {
        stub(task({ checklist_items: [] }), { status: 422, body: { message: 'x', errors: { results: ['Die Aufgabe hat keine Checkliste.'] } } });
        await mountPage();
        await click('[data-test=submit]');
        expect(document.body.querySelector('[data-test=error]')?.textContent).toContain('keine Checkliste');
    });

    it('Prüfung: Ergebnis, Mängel mit Folgeaufgabe und Sperre über die Prüf-Route', async () => {
        const calls = stub(task({ kind: 'inspection', checklist_items: [] }), { status: 200, body: { data: task({ kind: 'inspection', status: 'done', result: 'failed', completed_on: '2027-02-01', block_recommended: false }) } });
        await mountPage([...PERFORM, 'devices.manage']);
        expect(document.body.querySelector('[data-test=submit]') && (document.body.querySelector('[data-test=submit]') as HTMLButtonElement).disabled).toBe(true);
        await set('[data-test=result] select', 'failed');
        await click('[data-test=add-finding]');
        const area = document.body.querySelector('[data-test=finding] textarea') as HTMLTextAreaElement;
        area.value = 'Schutzleiter lose'; area.dispatchEvent(new Event('input'));
        const boxes = document.body.querySelectorAll('[data-test=finding] input[type=checkbox]');
        (boxes[0] as HTMLInputElement).click();
        await flushPromises();
        await click('[data-test=block] input');
        await click('[data-test=submit]');
        const post = calls.find((c) => c.method === 'POST')!;
        expect(post.url).toBe('/api/v1/inspection-tasks/t1/complete');
        expect(post.body.result).toBe('failed');
        expect(post.body.findings).toEqual([{ severity: 'minor', description: 'Schutzleiter lose', follow_up: true }]);
        expect(post.body.block_device).toBe(true);
        expect(document.body.querySelector('[data-test=finished-result]')?.textContent).toContain('Nicht bestanden');
    });

    it('ohne Recht zum Durchführen: nur Ansicht; abgeschlossene Aufgabe zeigt Ergebnis und Sperrempfehlung', async () => {
        stub(task());
        await mountPage(['maintenance.view']);
        expect(document.body.querySelector('[data-test=step]')).toBeNull();
        expect(document.body.textContent).toContain('Nur Ansicht');
        document.body.innerHTML = '';
        stub(task({ kind: 'inspection', status: 'done', result: 'failed', completed_on: '2027-02-01', block_recommended: true, instrument_warnings: 1 }));
        await mountPage();
        expect(document.body.querySelector('[data-test=block-recommended]')).not.toBeNull();
        expect(document.body.querySelector('[data-test=instrument-warning]')).not.toBeNull();
    });

    it('Bedienflächen sind groß: Ja/Nein und Navigation tragen eine Mindesthöhe', async () => {
        stub(task());
        await mountPage();
        for (const sel of ['[data-test=yes]', '[data-test=no]', '[data-test=next]']) expect(document.body.querySelector(sel)?.className).toMatch(/min-h-1[24]/);
    });
});

import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import { useToastStore } from '../../stores/toast';
import ReportPdfButton from './ReportPdfButton.vue';

const calls: { method: string; path: string; body?: unknown }[] = [];
let sequence: Record<string, unknown>[] = [];
let blobFails = false;
vi.mock('../../api/client', async (orig) => ({
    ...(await orig<typeof import('../../api/client')>()),
    api: vi.fn(async (method: string, path: string, body?: unknown) => { calls.push({ method, path, body }); return { data: sequence.shift() }; }),
    fetchBlob: vi.fn(async (path: string) => { calls.push({ method: 'BLOB', path }); if (blobFails) throw new Error('x'); return new Blob(['%PDF'], { type: 'application/pdf' }); }),
}));

function setup() {
    const pinia = createPinia();
    setActivePinia(pinia);
    const w = mount(ReportPdfButton, { props: { deviceId: 'dev-1', reportType: 'maintenance_report', subjectId: 'task-1' }, global: { plugins: [pinia, i18n] } });
    return { w, toast: useToastStore() };
}
beforeEach(() => {
    i18n.global.locale.value = 'de';
    calls.length = 0;
    blobFails = false;
    URL.createObjectURL = vi.fn(() => 'blob:x');
    URL.revokeObjectURL = vi.fn();
});
afterEach(() => { vi.useRealTimers(); });

describe('PDF-Protokoll-Schaltfläche', () => {
    it('fordert das Protokoll für die Aufgabe an und lädt das fertige PDF über die Dokumentroute', async () => {
        sequence = [{ id: 'r1', status: 'done', document_version_id: 'v1', error: null }];
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
        const { w, toast } = setup();
        await w.get('[data-test=report-pdf]').trigger('click');
        await flushPromises();
        expect(calls[0]).toEqual({ method: 'POST', path: '/api/v1/devices/dev-1/reports', body: { report_type: 'maintenance_report', subject_id: 'task-1' } });
        expect(calls[1]).toEqual({ method: 'BLOB', path: '/api/v1/document-versions/v1/download' });
        expect(click).toHaveBeenCalledOnce();
        expect(toast.items.at(-1)?.message).toContain('heruntergeladen');
        click.mockRestore();
    });

    it('fragt nach, bis das Protokoll fertig ist', async () => {
        vi.useFakeTimers();
        sequence = [{ id: 'r1', status: 'queued', document_version_id: null }, { id: 'r1', status: 'running', document_version_id: null }, { id: 'r1', status: 'done', document_version_id: 'v9' }];
        const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
        const { w } = setup();
        await w.get('[data-test=report-pdf]').trigger('click');
        await vi.advanceTimersByTimeAsync(2500);
        await flushPromises();
        expect(calls.filter((c) => c.method === 'GET').map((c) => c.path)).toEqual(['/api/v1/reports/r1', '/api/v1/reports/r1']);
        expect(calls.at(-1)?.path).toBe('/api/v1/document-versions/v9/download');
        click.mockRestore();
    });

    it('meldet einen fehlgeschlagenen Auftrag und lädt nichts', async () => {
        sequence = [{ id: 'r1', status: 'failed', document_version_id: null, error: 'x' }];
        const { w, toast } = setup();
        await w.get('[data-test=report-pdf]').trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.method === 'BLOB')).toBe(false);
        expect(toast.items.at(-1)?.message).toContain('nicht erstellt');
        expect(w.get('[data-test=report-pdf]').attributes('disabled')).toBeUndefined();
    });

    it('meldet einen fehlgeschlagenen Abruf', async () => {
        sequence = [{ id: 'r1', status: 'done', document_version_id: 'v1' }];
        blobFails = true;
        const { w, toast } = setup();
        await w.get('[data-test=report-pdf]').trigger('click');
        await flushPromises();
        expect(toast.items.at(-1)?.message).toContain('nicht erstellt');
    });
});

import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { i18n } from '../../i18n';
import AuditPage from './AuditPage.vue';

const row = (n: number) => ({
    id: `id${n}`, event: 'auth.login', label: 'Anmeldung', actor: `user${n}@example.test`, subject_type: 'App\\Models\\User',
    subject_id: `s${n}`, properties: null, ip: '127.0.0.1', created_at: '2026-12-25T10:00:00Z',
});
const types = [{ value: 'auth.login', label: 'Anmeldung' }, { value: 'export.created', label: 'Export erstellt' }];

function stub(pages: Record<number, unknown[]> = { 1: [row(1), row(2)] }, lastPage = 1) {
    const f = vi.fn(async (url: string) => {
        const page = Number(new URL(url, 'http://x').searchParams.get('page') ?? 1);
        const data = pages[page] ?? [];
        return { status: 200, ok: true, statusText: '', json: async () => ({ data, meta: { current_page: page, last_page: lastPage, total: 2 }, event_types: types }) } as Response;
    });
    vi.stubGlobal('fetch', f);
    return f;
}
const urls = (f: ReturnType<typeof stub>) => f.mock.calls.map((c) => String(c[0]));

async function mountPage() {
    setActivePinia(createPinia());
    const w = mount(AuditPage, { global: { plugins: [i18n] } });
    await flushPromises();
    return w;
}

beforeEach(() => { i18n.global.locale.value = 'de'; });
afterEach(() => vi.unstubAllGlobals());

describe('Audit-Log-Ansicht', () => {
    it('zeigt die Einträge in einer Tabelle', async () => {
        stub();
        const w = await mountPage();
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(w.text()).toContain('user1@example.test');
        expect(w.text()).toContain('User s1');
        expect(w.text()).toContain('2 Einträge');
    });

    it('wendet Filter an und beginnt wieder bei Seite 1', async () => {
        const f = stub();
        const w = await mountPage();
        await w.find('input:not([type=date])').setValue('anna@example.test');
        await w.find('select').setValue('auth.login');
        await w.find('form').trigger('submit');
        await flushPromises();
        const last = urls(f).at(-1)!;
        expect(last).toContain('actor=anna%40example.test');
        expect(last).toContain('event=auth.login');
        expect(last).toContain('page=1');
        expect(w.findAll('option').map((o) => o.text())).toContain('Export erstellt');
    });

    it('blättert und sperrt die Schaltflächen an den Rändern', async () => {
        const f = stub({ 1: [row(1)], 2: [row(2)] }, 2);
        const w = await mountPage();
        const [prev, next] = w.findAll('nav button');
        expect(prev.attributes('disabled')).toBeDefined();
        await next.trigger('click');
        await flushPromises();
        expect(urls(f).at(-1)).toContain('page=2');
        expect(w.find('[data-test=page]').text()).toBe('Seite 2 von 2');
        expect(w.findAll('nav button')[1].attributes('disabled')).toBeDefined();
    });

    it('der CSV-Export nutzt die aktuellen Filter, aber keine Seite', async () => {
        stub();
        const w = await mountPage();
        await w.find('input:not([type=date])').setValue('anna');
        expect(w.find('[data-test=export]').attributes('href')).toBe('/api/v1/audit-events/export?actor=anna');
    });

    it('zeigt einen Leerzustand und Fehler', async () => {
        stub({ 1: [] });
        expect((await mountPage()).text()).toContain('Keine Einträge');
        vi.stubGlobal('fetch', vi.fn(async () => ({ status: 500, ok: false, statusText: '', json: async () => ({}) }) as Response));
        expect((await mountPage()).find('[role=alert]').exists()).toBe(true);
    });

    it('Texte in vier Sprachen', async () => {
        stub();
        for (const [l, title] of [['en', 'Audit log'], ['ru', 'Журнал'], ['tr', 'Kayıt defteri']] as const) {
            i18n.global.locale.value = l;
            expect((await mountPage()).find('h1').text()).toBe(title);
        }
    });
});

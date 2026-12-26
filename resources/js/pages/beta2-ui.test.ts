import { flushPromises, mount } from '@vue/test-utils';
import swSource from '../../../public/sw.js?raw';
import manifestSource from '../../../public/manifest.webmanifest?raw';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../i18n';
import { useAuthStore, type SessionUser } from '../stores/auth';
import NotificationBell from '../components/app/NotificationBell.vue';
import TranslateButton from '../components/app/TranslateButton.vue';
import NotificationSettingsPage from './notifications/NotificationSettingsPage.vue';
import ServiceNewPage from './service/ServiceNewPage.vue';
import ServiceDetailPage from './service/ServiceDetailPage.vue';
import WarrantiesPanel from './warranties/WarrantiesPanel.vue';
import ReportsPage from './reports/ReportsPage.vue';
import SettingsPage from './settings/SettingsPage.vue';
import TemporaryAccessPage from './users/TemporaryAccessPage.vue';
import PortalPage from './portal/PortalPage.vue';
import { visibleNavigation } from '../navigation';

const uploads: string[] = [];
// Datei-Upload läuft über XMLHttpRequest und wird hier ersetzt
vi.mock('../api/client', async (orig) => ({ ...(await orig<typeof import('../api/client')>()), apiUpload: vi.fn(async (path: string) => { uploads.push(path); return {}; }) }));

const me = (permissions: string[]): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions, support_access: null,
});
type Call = { method: string; url: string; body?: unknown };
type Handler = (body: unknown) => { status?: number; body: unknown };

function stub(handlers: Record<string, Handler> = {}) {
    const calls: Call[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
        const method = init?.method ?? 'GET';
        const body = init?.body && typeof init.body === 'string' ? JSON.parse(init.body) : undefined;
        calls.push({ method, url, body });
        const key = Object.keys(handlers).find((k) => `${method} ${url}`.startsWith(k));
        const r = key ? handlers[key](body) : { body: { data: [] } };
        const status = r.status ?? 200;
        return { status, ok: status < 400, statusText: 'x', json: async () => r.body } as Response;
    }));
    return calls;
}
async function mountWith(component: object, permissions: string[], props: Record<string, unknown> = {}, path = '/') {
    const pinia = createPinia();
    setActivePinia(pinia);
    useAuthStore().user = me(permissions);
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/service/:id', component: { template: '<i/>' } }, { path: '/:p(.*)*', component: { template: '<i/>' } }] });
    await router.push(path);
    const w = mount(component, { props, global: { plugins: [pinia, i18n, router] }, attachTo: document.body });
    await flushPromises();
    return w;
}
beforeEach(() => { i18n.global.locale.value = 'de'; localStorage.clear(); });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Benachrichtigungen', () => {
    const list = (unread: number, read = false) => ({ data: [{ id: 'n1', text: 'Frist bald', link: '/geraete/1', read, created_at: '2027-01-01T10:00:00Z' }], meta: { unread } });

    it('zeigt den Ungelesen-Zähler, kündigt ihn an und markiert beim Öffnen als gelesen', async () => {
        const calls = stub({ 'GET /api/v1/notifications': () => ({ body: list(1) }), 'POST /api/v1/notifications/read': () => ({ body: { data: [] } }) });
        const w = await mountWith(NotificationBell, []);
        expect(w.find('[data-test=unread]').text()).toBe('1');
        expect(w.find('[data-test=announce]').text()).toContain('1');
        await w.find('[data-test=bell]').trigger('click');
        await w.find('[data-test=item]').trigger('click');
        await flushPromises();
        expect(calls.find((c) => c.url === '/api/v1/notifications/read')?.body).toEqual({ ids: ['n1'] });
        expect(w.find('[data-test=unread]').exists()).toBe(false);
    });

    it('zeigt einen Leerzustand und fragt im Takt erneut ab', async () => {
        vi.useFakeTimers();
        const calls = stub({ 'GET /api/v1/notifications': () => ({ body: { data: [], meta: { unread: 0 } } }) });
        const w = await mountWith(NotificationBell, [], { intervalMs: 1000 });
        await vi.advanceTimersByTimeAsync(2100);
        vi.useRealTimers();
        expect(calls.filter((c) => c.url.startsWith('/api/v1/notifications')).length).toBeGreaterThanOrEqual(3);
        await w.find('[data-test=bell]').trigger('click');
        expect(w.find('[data-test=empty]').exists()).toBe(true);
    });

    it('speichert die Einstellungen je Kategorie und Kanal', async () => {
        const prefs = [
            { category: 'deadline', channel: 'in_app', enabled: true, frequency: 'immediate' },
            { category: 'deadline', channel: 'email', enabled: true, frequency: 'immediate' },
        ];
        const calls = stub({ 'GET /api/v1/notification-preferences': () => ({ body: { data: prefs } }), 'PUT /api/v1/notification-preferences': (b) => ({ body: { data: (b as { preferences: unknown[] }).preferences } }) });
        const w = await mountWith(NotificationSettingsPage, []);
        expect(w.find('[data-test=cat-deadline]').text()).toContain('Fristen');
        await w.find('select').setValue('daily');
        await w.find('[data-test=save]').trigger('click');
        await flushPromises();
        const put = calls.find((c) => c.method === 'PUT')!.body as { preferences: { channel: string; frequency: string }[] };
        expect(put.preferences.find((p) => p.channel === 'email')!.frequency).toBe('daily');
    });
});

describe('Störung melden', () => {
    it('übernimmt das Gerät, zeigt den Patientendaten-Hinweis, sendet Fotos und löscht den Entwurf', async () => {
        const calls = stub({
            'GET /api/v1/devices': () => ({ body: { data: [{ id: 'd1', name: 'Pumpe' }] } }),
            'POST /api/v1/service-requests': () => ({ status: 201, body: { data: { id: 'r1' } } }),
        });
        const w = await mountWith(ServiceNewPage, ['service.create'], {}, '/service/neu?device=d1');
        expect(w.find('[data-test=patient-notice]').text()).toContain('Patientendaten');
        await w.find('[data-test=title] input').setValue('Pumpe leckt');
        expect(localStorage.getItem('devicebook.draft.service-new')).toContain('Pumpe leckt');
        const input = w.find('[data-test=photos]').element as HTMLInputElement;
        Object.defineProperty(input, 'files', { value: [new File(['x'], 'foto.jpg', { type: 'image/jpeg' })] });
        await w.find('[data-test=photos]').trigger('change');
        await w.find('form').trigger('submit');
        await flushPromises();
        const post = calls.find((c) => c.method === 'POST' && c.url === '/api/v1/service-requests')!;
        expect(post.body).toMatchObject({ device_id: 'd1', title: 'Pumpe leckt' });
        expect(uploads).toEqual(['/api/v1/service-requests/r1/attachments']);
        expect(localStorage.getItem('devicebook.draft.service-new')).toBeNull();
    });

    it('stellt einen gespeicherten Entwurf nach Neustart wieder her und behält ihn bei Fehler', async () => {
        localStorage.setItem('devicebook.draft.service-new', JSON.stringify({ device_id: '', title: 'Entwurf-Titel', description: '', priority: 'high' }));
        stub({ 'POST /api/v1/service-requests': () => ({ status: 422, body: { message: 'x', errors: { title: ['Pflicht'] } } }) });
        const w = await mountWith(ServiceNewPage, ['service.create'], {}, '/service/neu');
        expect((w.find('[data-test=title] input').element as HTMLInputElement).value).toBe('Entwurf-Titel');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(localStorage.getItem('devicebook.draft.service-new')).toContain('Entwurf-Titel');
    });
});

describe('Serviceanfrage', () => {
    const detail = (over: Record<string, unknown> = {}) => ({
        data: {
            id: 'r1', reference: 'SR-1', title: 'Defekt', description: 'Text', status: 'new', priority: 'normal', device_id: 'd1', device_name: 'Pumpe', assignee_id: null,
            allowed_transitions: ['in_review'], status_changes: [{ from: null, to: 'new', reason: null, user_name: 'A', occurred_at: '2027-01-01T10:00:00Z' }],
            messages: [{ id: 'm1', visibility: 'customer', body: 'Hallo', author_name: 'A', created_at: '2027-01-01T10:00:00Z' }],
            appointments: [], linked_tasks: [{ id: 't1', kind: 'maintenance', title: 'Wartung X', completed_on: '2027-01-02' }], attachments: [], attachment_notice: 'Hinweis', work_orders: [], ...over,
        },
    });

    it('zeigt nur erlaubte Übergänge, Verlauf und verknüpfte Wartungen', async () => {
        stub({ 'GET /api/v1/service-requests/': () => ({ body: detail() }) });
        const w = await mountWith(ServiceDetailPage, ['service.view', 'service.reply'], {}, '/service/r1');
        const opts = w.findAll('[data-test=next] option').map((o) => o.text());
        expect(opts).toEqual(['–', 'In Prüfung']);
        expect(w.find('[data-test=history]').text()).toContain('Neu');
        expect(w.find('[data-test=linked]').text()).toContain('Wartung X');
    });

    it('blendet die Statusänderung ohne erlaubte Übergänge aus', async () => {
        stub({ 'GET /api/v1/service-requests/': () => ({ body: detail({ allowed_transitions: [] }) }) });
        const w = await mountWith(ServiceDetailPage, ['service.view', 'service.reply'], {}, '/service/r1');
        expect(w.find('[data-test=transition]').exists()).toBe(false);
    });
});

describe('Übersetzen auf Klick', () => {
    const props = { sourceType: 'service_message', sourceId: 'm1', field: 'body', original: 'Hallo Welt' };

    it('übersetzt nie automatisch, zeigt zuerst den Hinweis und kennzeichnet maschinelle Übersetzung', async () => {
        const calls = stub({
            'GET /api/v1/settings/ai-translation': () => ({ body: { data: { consent_notice: 'Daten gehen an KI' } } }),
            'POST /api/v1/translations': () => ({ body: { data: { text: 'Hello world' } } }),
        });
        const w = await mountWith(TranslateButton, ['translations.use'], props);
        expect(calls.some((c) => c.url === '/api/v1/translations')).toBe(false);
        expect(w.find('[data-test=text]').text()).toBe('Hallo Welt');
        await w.find('[data-test=translate-btn]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=notice]').text()).toContain('Daten gehen an KI');
        expect(calls.some((c) => c.url === '/api/v1/translations')).toBe(false);
        await w.find('[data-test=confirm]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=text]').text()).toBe('Hello world');
        expect(w.find('[data-test=machine]').text()).toContain('maschinell übersetzt');
        await w.find('[data-test=toggle]').trigger('click');
        expect(w.find('[data-test=text]').text()).toBe('Hallo Welt');
    });

    it('zeigt ohne Berechtigung nur das Original und für Wartungsvorlagen „Original maßgeblich“', async () => {
        stub();
        const w = await mountWith(TranslateButton, [], props);
        expect(w.find('[data-test=translate-btn]').exists()).toBe(false);
        expect(w.text()).toContain('Hallo Welt');
        const w2 = await mountWith(TranslateButton, ['translations.use'], { ...props, originalAuthoritative: true });
        expect(w2.find('[data-test=authoritative]').text()).toContain('Original maßgeblich');
    });

    it('meldet ein ausgeschöpftes Kontingent verständlich', async () => {
        stub({ 'GET /api/v1/settings/ai-translation': () => ({ body: { data: { consent_notice: 'x' } } }), 'POST /api/v1/translations': () => ({ status: 429, body: { message: 'q' } }) });
        const w = await mountWith(TranslateButton, ['translations.use'], props);
        await w.find('[data-test=translate-btn]').trigger('click');
        await flushPromises();
        await w.find('[data-test=confirm]').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=error]').text()).toContain('kontingent');
    });
});

describe('Garantie', () => {
    const w1 = { id: 'w1', device_id: 'd1', device_name: 'Pumpe', provider: 'Hersteller', starts_on: '2026-01-01', effective_ends_on: '2028-01-01', status: 'ok', days_remaining: 300 };

    it('zeigt die Übersicht, den Hinweis zum Garantiefall und dokumentiert einen Fall', async () => {
        const calls = stub({
            'GET /api/v1/devices/d1/warranties': () => ({ body: { data: [w1] } }),
            'GET /api/v1/warranties/w1': () => ({ body: { data: { ...w1, extensions: [], claims: [], claim_notice: 'Kein automatischer Anspruch' } } }),
            'POST /api/v1/warranties/w1/claims': () => ({ status: 201, body: { data: {} } }),
        });
        const w = await mountWith(WarrantiesPanel, ['warranties.view', 'warranties.manage'], { deviceId: 'd1' });
        expect(w.find('[data-test=row]').text()).toContain('Gültig');
        await w.find('[data-test=row] button').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=claim-notice]').text()).toContain('Kein automatischer Anspruch');
        await w.find('[data-test=claim]').trigger('click');
        await w.find('[data-test=reported] input').setValue('2027-02-01');
        await w.find('[data-test=claim-desc] textarea').setValue('Defekt');
        await w.find('[data-test=form]').trigger('submit');
        await flushPromises();
        expect(calls.find((c) => c.url === '/api/v1/warranties/w1/claims')?.body).toEqual({ reported_on: '2027-02-01', description: 'Defekt' });
    });

    it('bietet ohne Verwaltungsrecht weder Anlegen noch Verlängern', async () => {
        stub({ 'GET /api/v1/devices/d1/warranties': () => ({ body: { data: [w1] } }), 'GET /api/v1/warranties/w1': () => ({ body: { data: { ...w1, extensions: [], claims: [], claim_notice: 'x' } } }) });
        const w = await mountWith(WarrantiesPanel, ['warranties.view'], { deviceId: 'd1' });
        await w.find('[data-test=row] button').trigger('click');
        await flushPromises();
        expect(w.find('[data-test=new]').exists()).toBe(false);
        expect(w.find('[data-test=extend]').exists()).toBe(false);
    });
});

describe('Berichtscenter', () => {
    it('zeigt Verlauf, Fehlschläge und Download nur für fertige Läufe', async () => {
        const run = (id: string, status: string, extra = {}) => ({ id, kind: 'inventory', status, total: 1, error: null, downloadable: status === 'done', created_at: '2027-01-01T10:00:00Z', created_by_name: 'A', ...extra });
        const calls = stub({
            'GET /api/v1/exports': () => ({ body: { data: [run('a', 'done'), run('b', 'failed', { error: 'Zeitüberschreitung' })] } }),
            'POST /api/v1/exports/reports': () => ({ status: 202, body: { data: {} } }),
        });
        const w = await mountWith(ReportsPage, ['devices.export']);
        const rows = w.findAll('[data-test=run]');
        expect(rows).toHaveLength(2);
        expect(rows[0].find('[data-test=download]').exists()).toBe(true);
        expect(rows[1].find('[data-test=download]').exists()).toBe(false);
        expect(rows[1].find('[data-test=failure]').text()).toContain('Zeitüberschreitung');
        await w.find('[data-test=start]').trigger('click');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(calls.find((c) => c.url === '/api/v1/exports/reports')?.body).toEqual({ type: 'inventory' });
    });
});

describe('Einstellungen', () => {
    it('lässt die KI-Übersetzung ohne Lizenz nicht aktivieren', async () => {
        stub({
            'GET /api/v1/settings/ai-translation': () => ({ body: { data: { available: false, licensed: false, approved: true, enabled: false, usable: false, consent_at: null, quota: 0, used: 0, consent_notice: 'n' } } }),
            'GET /api/v1/integrations/bizzify': () => ({ body: { data: { available: false, enabled: false } } }),
        });
        const w = await mountWith(SettingsPage, ['settings.view', 'settings.manage']);
        expect(w.find('[data-test=ai-unavailable]').text()).toContain('Lizenz');
        expect(w.find('[data-test=ai-switch]').exists()).toBe(false);
        expect(w.find('[data-test=bizzify]').exists()).toBe(false);
    });

    it('zeigt die Hinweise und aktiviert mit Einwilligung', async () => {
        const calls = stub({
            'GET /api/v1/settings/ai-translation': () => ({ body: { data: { available: true, licensed: true, approved: true, enabled: false, usable: false, consent_at: null, quota: 1000, used: 10, consent_notice: 'Hinweistext' } } }),
            'PUT /api/v1/settings/ai-translation': (b) => ({ body: { data: { available: true, licensed: true, approved: true, enabled: true, usable: true, consent_at: 'x', quota: 1000, used: 10, consent_notice: 'Hinweistext', echo: b } } }),
            'GET /api/v1/integrations/bizzify': () => ({ body: { data: { available: true, enabled: false } } }),
        });
        const w = await mountWith(SettingsPage, ['settings.view', 'settings.manage']);
        expect(w.find('[data-test=ai-notice]').text()).toBe('Hinweistext');
        expect(w.find('[data-test=bizzify]').exists()).toBe(true);
        await w.find('[data-test=ai-consent] input').setValue(true);
        await w.find('[data-test=ai-switch]').trigger('click');
        await flushPromises();
        expect(calls.find((c) => c.method === 'PUT')?.body).toEqual({ enabled: true, consent: true });
    });
});

describe('Kundenportal und Navigation', () => {
    it('zeigt Kunden Geräte, Störungsmeldung und Export; ohne Recht keine Exportaktion', async () => {
        const calls = stub({ 'GET /api/v1/devices': () => ({ body: { data: [{ id: 'd1', name: 'Pumpe', serial_number: 'S1' }] } }), 'POST /api/v1/exports/reports': () => ({ status: 202, body: { data: {} } }) });
        const w = await mountWith(PortalPage, ['service.create', 'devices.view', 'devices.export']);
        expect(w.find('[data-test=devices]').text()).toContain('Pumpe');
        expect(w.find('[data-test=report-fault]').attributes('href')).toBe('/service/neu');
        await w.find('[data-test=export]').trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.url === '/api/v1/exports/reports')).toBe(true);
        const w2 = await mountWith(PortalPage, ['service.create']);
        expect(w2.find('[data-test=export]').exists()).toBe(false);
    });

    it('die Navigation des Kundenportals gilt nur ohne interne Inhalte', () => {
        const customer = visibleNavigation((p) => ['service.create', 'devices.view'].includes(p)).map((i) => i.key);
        const staff = visibleNavigation((p) => ['service.create', 'devices.view', 'content.view_internal'].includes(p)).map((i) => i.key);
        expect(customer).toContain('portal');
        expect(staff).not.toContain('portal');
    });
});

describe('PWA', () => {
    const sw = swSource;
    const manifest = JSON.parse(manifestSource) as { icons: { src: string }[] };
    const icons = Object.keys(import.meta.glob('../../../public/icons/*', { query: '?url' }));

    it('der Service Worker speichert nie API-Antworten oder Seitenaufrufe', () => {
        expect(sw).toContain("startsWith('/api/')");
        expect(sw).toContain("mode === 'navigate'");
        expect(sw).toMatch(/return;\s*\n\s*if \(url\.pathname\.startsWith\('\/build\/assets\/'\)/);
    });

    it('das Manifest ist installierbar (Name, Start, Anzeige, Symbole)', () => {
        expect(manifest).toMatchObject({ display: 'standalone', start_url: '/' });
        expect(manifest.icons.some((i) => i.src === '/icons/icon-512.png')).toBe(true);
        for (const i of manifest.icons) expect(icons.some((f) => f.endsWith(i.src.replace('/icons/', '/icons/')))).toBe(true);
    });
});

describe('Service-Arbeitsbereich', () => {
    const base = { id: 'r1', reference: 'SR-1', title: 'Defekt', description: null, status: 'in_progress', priority: 'normal', device_id: 'd1', device_name: 'Pumpe', organization_id: 'o1', assignee_id: null, allowed_transitions: [], status_changes: [], messages: [], appointments: [], linked_tasks: [], attachments: [], attachment_notice: '', work_orders: [] };
    const handlers = () => ({
        'GET /api/v1/service-requests/r1': () => ({ body: { data: base } }),
        'GET /api/v1/organizations/o1/responsibles': () => ({ body: { data: [{ id: 'u9', name: 'Tina Technik' }] } }),
        'GET /api/v1/calendar': () => ({ body: { data: [{ id: 't1', title: 'Jahreswartung', device_name: 'Pumpe' }] } }),
        'POST /api/v1/service-requests/r1/': () => ({ body: { data: {} } }),
    });

    it('weist zu, legt Termin an, verknüpft eine Wartung und dokumentiert Arbeit', async () => {
        const calls = stub(handlers());
        const w = await mountWith(ServiceDetailPage, ['service.view', 'service.reply', 'service.manage', 'service.work'], {}, '/service/r1');
        await w.find('[data-test=assignee] select').setValue('u9');
        await w.find('[data-test=assign-form]').trigger('submit');
        await w.find('[data-test=starts] input').setValue('2027-03-01T09:00');
        await w.find('[data-test=ends] input').setValue('2027-03-01T10:00');
        await w.find('[data-test=appt-form]').trigger('submit');
        await w.find('[data-test=task] select').setValue('t1');
        await w.find('[data-test=link-form]').trigger('submit');
        await w.find('[data-test=performed] input').setValue('2027-03-01');
        await w.find('[data-test=work-done] textarea').setValue('Dichtung getauscht');
        await w.find('[data-test=work-form]').trigger('submit');
        await flushPromises();
        const posted = (suffix: string) => calls.find((c) => c.method === 'POST' && c.url.endsWith(suffix))?.body;
        expect(posted('/assign')).toEqual({ assignee_id: 'u9' });
        expect(posted('/appointments')).toMatchObject({ starts_at: '2027-03-01T09:00', ends_at: '2027-03-01T10:00' });
        expect(posted('/linked-tasks')).toEqual({ task_id: 't1' });
        expect(posted('/work-orders')).toEqual({ performed_on: '2027-03-01', work_done: 'Dichtung getauscht', duration_minutes: null });
    });

    it('zeigt ohne Rechte keinen Arbeitsbereich', async () => {
        stub(handlers());
        const w = await mountWith(ServiceDetailPage, ['service.view'], {}, '/service/r1');
        expect(w.find('[data-test=work-panel]').exists()).toBe(false);
    });
});

describe('Externe Prüfer', () => {
    const row = { id: 'a1', organization_id: 'o1', name: 'Peter Prüfer', email: 'p@example.test', purpose: null, state: 'active', expires_at: '2027-03-01T10:00:00Z' };

    it('lädt ein, zeigt Ablauf und widerruft sofort', async () => {
        const calls = stub({
            'GET /api/v1/temporary-access': () => ({ body: { data: [row] } }),
            'GET /api/v1/organizations': () => ({ body: { data: [{ id: 'o1', name: 'Klinik' }] } }),
            'POST /api/v1/temporary-access/a1/revoke': () => ({ body: { data: {} } }),
            'POST /api/v1/temporary-access': () => ({ status: 201, body: { data: {} } }),
        });
        const w = await mountWith(TemporaryAccessPage, ['users.view', 'users.manage']);
        expect(w.find('[data-test=row]').text()).toContain('Aktiv');
        await w.find('[data-test=org] select').setValue('o1');
        await w.find('[data-test=name] input').setValue('Neu Prüfer');
        await w.find('[data-test=email] input').setValue('n@example.test');
        await w.find('[data-test=expires] input').setValue('2027-03-01T10:00');
        await w.find('[data-test=invite-form]').trigger('submit');
        await flushPromises();
        expect(calls.find((c) => c.url === '/api/v1/temporary-access' && c.method === 'POST')?.body).toMatchObject({ organization_id: 'o1', email: 'n@example.test' });
        await w.find('[data-test=revoke]').trigger('click');
        await flushPromises();
        expect(calls.some((c) => c.url === '/api/v1/temporary-access/a1/revoke')).toBe(true);
    });

    it('ohne Verwaltungsrecht gibt es weder Formular noch Widerruf', async () => {
        stub({ 'GET /api/v1/temporary-access': () => ({ body: { data: [row] } }) });
        const w = await mountWith(TemporaryAccessPage, ['users.view']);
        expect(w.find('[data-test=invite-form]').exists()).toBe(false);
        expect(w.find('[data-test=revoke]').exists()).toBe(false);
    });
});

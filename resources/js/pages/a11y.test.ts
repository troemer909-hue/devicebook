import axe from 'axe-core';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { i18n } from '../i18n';
import { useAuthStore, type SessionUser } from '../stores/auth';
import LoginPage from './auth/LoginPage.vue';
import MfaPage from './auth/MfaPage.vue';
import ForgotPasswordPage from './auth/ForgotPasswordPage.vue';
import DashboardPage from './DashboardPage.vue';
import DevicesPage from './devices/DevicesPage.vue';
import CustomersPage from './customers/CustomersPage.vue';
import CalendarPage from './maintenance/CalendarPage.vue';
import ServiceListPage from './service/ServiceListPage.vue';
import ServiceNewPage from './service/ServiceNewPage.vue';
import WarrantiesPage from './warranties/WarrantiesPage.vue';
import ReportsPage from './reports/ReportsPage.vue';
import SettingsPage from './settings/SettingsPage.vue';
import NotificationSettingsPage from './notifications/NotificationSettingsPage.vue';
import TemporaryAccessPage from './users/TemporaryAccessPage.vue';
import PortalPage from './portal/PortalPage.vue';
import ForbiddenPage from './errors/ForbiddenPage.vue';
import NotFoundPage from './errors/NotFoundPage.vue';

/**
 * DB-104: automatische Barrierefreiheitsprüfung (axe-core, WCAG 2.1 A/AA) der Kernseiten in jsdom.
 * Grenzen: jsdom hat kein Layout – Farbkontrast, Zielgrößen und Fokusreihenfolge werden hier NICHT geprüft
 * (siehe docs/qualitaet/barrierefreiheit.md). Der Test findet fehlende Beschriftungen, Rollen, Überschriftenebenen u. ä.
 */
const me = (): SessionUser => ({
    id: 'u', name: 'U', email: 'u@example.test', locale: 'de', tenant: null, organization_scope: 'all', organization_ids: null, is_platform_admin: false,
    mfa_enabled: false, mfa_required: false, permissions: ['devices.view', 'devices.manage', 'service.view', 'service.manage', 'service.create', 'warranties.view', 'warranties.manage', 'reports.view', 'reports.export', 'settings.view', 'settings.manage', 'organizations.view', 'organizations.manage', 'users.view', 'users.manage', 'maintenance.view'], support_access: null,
});

function stub() {
    vi.stubGlobal('fetch', vi.fn(async () => ({ status: 200, ok: true, statusText: 'x', json: async () => ({ data: [], meta: {} }) }) as Response));
}

const pages: Record<string, object> = {
    Anmeldung: LoginPage, 'Zweiter Faktor': MfaPage, 'Passwort vergessen': ForgotPasswordPage, Dashboard: DashboardPage, Geräteliste: DevicesPage, Kunden: CustomersPage,
    Kalender: CalendarPage, Serviceliste: ServiceListPage, 'Serviceanfrage neu': ServiceNewPage, Garantien: WarrantiesPage, Berichte: ReportsPage, Einstellungen: SettingsPage,
    'Benachrichtigungen': NotificationSettingsPage, Zeitzugänge: TemporaryAccessPage, Kundenportal: PortalPage, Zugriff: ForbiddenPage, 'Nicht gefunden': NotFoundPage,
};

beforeEach(() => { i18n.global.locale.value = 'de'; localStorage.clear(); });
afterEach(() => { vi.unstubAllGlobals(); document.body.innerHTML = ''; });

describe('Barrierefreiheit (axe-core)', () => {
    for (const [name, component] of Object.entries(pages)) {
        it(`${name}: keine Verstöße gegen WCAG 2.1 A/AA (ohne Layout-Regeln)`, async () => {
            stub();
            const pinia = createPinia();
            setActivePinia(pinia);
            useAuthStore().user = me();
            const router = createRouter({ history: createMemoryHistory(), routes: [...['login', 'forgot-password', 'dashboard'].map((name) => ({ name, path: `/${name}`, component: { template: '<i/>' } })), { path: '/:p(.*)*', component: { template: '<i/>' } }] });
            await router.push('/');
            const host = document.createElement('main');
            document.body.appendChild(host);
            mount(component, { global: { plugins: [pinia, i18n, router] }, attachTo: host });
            await flushPromises();
            const result = await axe.run(host, {
                runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
                rules: { 'color-contrast': { enabled: false }, region: { enabled: false } },
            });
            const summary = result.violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`);
            expect(summary).toEqual([]);
        });
    }

    it('Gegenprobe: erkennt ein Eingabefeld ohne Beschriftung', async () => {
        const host = document.createElement('main');
        host.innerHTML = '<input type="text"><img src="x.png">';
        document.body.appendChild(host);
        const result = await axe.run(host, { runOnly: { type: 'tag', values: ['wcag2a'] } });
        expect(result.violations.map((v) => v.id)).toEqual(expect.arrayContaining(['label', 'image-alt']));
    });
});

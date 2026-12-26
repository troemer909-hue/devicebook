import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { resolveAccess } from './guard';
import DashboardPage from '../pages/DashboardPage.vue';

const auth = { layout: 'auth' as const, public: true };
const placeholder = () => import('../pages/ComingSoonPage.vue');

export const routes: RouteRecordRaw[] = [
    { path: '/login', name: 'login', component: () => import('../pages/auth/LoginPage.vue'), meta: { ...auth, guestOnly: true } },
    { path: '/login/mfa-einrichtung', name: 'login-mfa-setup', component: () => import('../pages/auth/MfaSetupPage.vue'), meta: { ...auth, requiresMfaPending: true, mfaSetupPage: true } },
    { path: '/login/mfa', name: 'login-mfa', component: () => import('../pages/auth/MfaPage.vue'), meta: { ...auth, requiresMfaPending: true } },
    { path: '/passwort-vergessen', name: 'forgot-password', component: () => import('../pages/auth/ForgotPasswordPage.vue'), meta: { ...auth, guestOnly: true } },
    // Ziel der Links in den E-Mails (Zurücksetzen und Einladung, ?invitation=1)
    { path: '/reset-password', name: 'reset-password', component: () => import('../pages/auth/ResetPasswordPage.vue'), meta: { ...auth } },

    { path: '/', name: 'dashboard', component: DashboardPage },
    { path: '/kunden', name: 'customers', component: () => import('../pages/customers/CustomersPage.vue'), meta: { permission: 'organizations.view' } },
    { path: '/geraete', name: 'devices', component: () => import('../pages/devices/DevicesPage.vue'), meta: { permission: 'devices.view' } },
    { path: '/scan', name: 'scan', component: () => import('../pages/devices/ScanPage.vue'), meta: { permission: 'devices.view' } },
    // QR-Ziel: ohne Anmeldung leitet der Wächter zum Login um (mit Rückkehr hierher); die Seite zeigt nie Gerätedaten
    { path: '/q/:token', name: 'qr', component: () => import('../pages/devices/QrResolvePage.vue') },
    { path: '/geraete/import', name: 'device-import', component: () => import('../pages/devices/ImportPage.vue'), meta: { permission: 'devices.import' } },
    { path: '/geraete/:id', name: 'device', component: () => import('../pages/devices/DevicePage.vue'), meta: { permission: 'devices.view' } },
    // Kalender (DB-076) und Wartung/Prüfung durchführen (DB-071)
    { path: '/wartungen', name: 'calendar', component: () => import('../pages/maintenance/CalendarPage.vue'), meta: { permission: 'maintenance.view' } },
    { path: '/aufgaben/:id', name: 'task', component: () => import('../pages/maintenance/TaskRunPage.vue'), meta: { permission: 'maintenance.view' } },
    { path: '/katalog', name: 'catalog', component: () => import('../pages/catalog/ModelsPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/katalog/modelle/:id', name: 'catalog-model', component: () => import('../pages/catalog/ModelDetailPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/katalog/hersteller', name: 'catalog-manufacturers', component: () => import('../pages/catalog/ManufacturersPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/katalog/kategorien', name: 'catalog-categories', component: () => import('../pages/catalog/CategoriesPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/katalog/typen', name: 'device-types', component: () => import('../pages/catalog/DeviceTypesPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/katalog/checklisten', name: 'checklists', component: () => import('../pages/catalog/ChecklistsPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/katalog/checklisten/:id', name: 'checklist', component: () => import('../pages/catalog/ChecklistEditorPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/katalog/typen/:id', name: 'device-type', component: () => import('../pages/catalog/DeviceTypeEditorPage.vue'), meta: { permission: 'catalog.view' } },
    { path: '/standorte', name: 'sites', component: () => import('../pages/sites/SitesPage.vue'), meta: { permission: 'sites.view' } },
    { path: '/benutzer', name: 'users', component: () => import('../pages/users/UsersPage.vue'), meta: { permission: 'users.view' } },
    { path: '/profil', name: 'profile', component: () => import('../pages/profile/ProfilePage.vue') },
    { path: '/protokoll', name: 'audit', component: () => import('../pages/audit/AuditPage.vue'), meta: { permission: 'audit.view' } },
    { path: '/einstellungen', name: 'settings', component: () => import('../pages/settings/SettingsPage.vue'), meta: { permission: 'settings.view' } },
    { path: '/einstellungen/benachrichtigungen', name: 'notification-settings', component: () => import('../pages/notifications/NotificationSettingsPage.vue') },
    { path: '/zeitzugaenge', name: 'temporary-access', component: () => import('../pages/users/TemporaryAccessPage.vue'), meta: { permission: 'users.view' } },
    { path: '/portal', name: 'portal', component: () => import('../pages/portal/PortalPage.vue'), meta: { permission: 'service.create' } },
    { path: '/service', name: 'service', component: () => import('../pages/service/ServiceListPage.vue'), meta: { permission: 'service.view' } },
    { path: '/service/neu', name: 'service-new', component: () => import('../pages/service/ServiceNewPage.vue'), meta: { permission: 'service.create' } },
    { path: '/service/:id', name: 'service-detail', component: () => import('../pages/service/ServiceDetailPage.vue'), meta: { permission: 'service.view' } },
    { path: '/garantien', name: 'warranties', component: () => import('../pages/warranties/WarrantiesPage.vue'), meta: { permission: 'warranties.view' } },
    { path: '/berichte', name: 'reports', component: () => import('../pages/reports/ReportsPage.vue'), meta: { permission: 'devices.export' } },

    { path: '/support-zugriff', name: 'support-access', component: () => import('../pages/support/SupportAccessPage.vue'), meta: { permission: 'support.grant' } },
    { path: '/mandanten', name: 'tenants', component: () => import('../pages/platform/TenantsPage.vue'), meta: { permission: 'platform.manage_tenants' } },

    { path: '/403', name: 'forbidden', component: () => import('../pages/errors/ForbiddenPage.vue') },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('../pages/errors/NotFoundPage.vue') },
];

// Showcase nur im Entwicklungsmodus
if (import.meta.env.DEV) {
    routes.push({ path: '/_design', name: 'design', component: () => import('../pages/DesignPage.vue'), meta: { public: true } });
}

export function createAppRouter(history = createWebHistory()) {
    const router = createRouter({ history, routes });
    router.beforeEach((to) => resolveAccess(to, useAuthStore()));
    return router;
}

export const router = createAppRouter();

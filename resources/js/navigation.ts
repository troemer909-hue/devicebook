/** Navigation der App: Einträge erscheinen nur, wenn die Berechtigung vorhanden ist (Konzept 3.1, 16). */
export interface NavItem {
    key: string; // Übersetzungsschlüssel nav.<key>
    path: string;
    permission?: string; // ohne Angabe: für jeden angemeldeten Benutzer
    /** Im Eigenbetrieb gibt es genau einen Kunden: Kundenverwaltung entfällt. */
    hideInOwnOperation?: boolean;
    /** Eintrag entfällt, wenn diese Berechtigung vorhanden ist (Kundenportal nur für Kundenbenutzer ohne interne Inhalte). */
    hideWith?: string;
}

/** Neue Module tragen hier ihren Eintrag ein. Fehlt die Berechtigung (z. B. Modul nicht aktiv), bleibt der Eintrag unsichtbar. */
export const NAVIGATION: NavItem[] = [
    { key: 'dashboard', path: '/' },
    { key: 'portal', path: '/portal', permission: 'service.create', hideWith: 'content.view_internal' },
    { key: 'devices', path: '/geraete', permission: 'devices.view' },
    { key: 'scan', path: '/scan', permission: 'devices.view' },
    { key: 'catalog', path: '/katalog', permission: 'catalog.view' },
    { key: 'sites', path: '/standorte', permission: 'sites.view' },
    { key: 'maintenance', path: '/wartungen', permission: 'maintenance.view' },
    { key: 'inspections', path: '/pruefungen', permission: 'inspections.view' },
    { key: 'service', path: '/service', permission: 'service.view' },
    { key: 'documents', path: '/dokumente', permission: 'documents.view' },
    { key: 'warranties', path: '/garantien', permission: 'warranties.view' },
    { key: 'reports', path: '/berichte', permission: 'devices.export' },
    { key: 'customers', path: '/kunden', permission: 'organizations.view', hideInOwnOperation: true },
    { key: 'users', path: '/benutzer', permission: 'users.view' },
    { key: 'audit', path: '/protokoll', permission: 'audit.view' },
    { key: 'settings', path: '/einstellungen', permission: 'settings.view' },
    { key: 'support', path: '/support-zugriff', permission: 'support.grant' },
    { key: 'tenants', path: '/mandanten', permission: 'platform.manage_tenants' },
];

export function visibleNavigation(can: (permission: string) => boolean, items: NavItem[] = NAVIGATION, ownOperation = false): NavItem[] {
    return items.filter((i) => (i.permission === undefined || can(i.permission)) && !(i.hideWith && can(i.hideWith)) && !(ownOperation && i.hideInOwnOperation));
}

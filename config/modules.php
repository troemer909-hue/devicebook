<?php

/*
| Berechtigungskatalog der Module (Konzept 2, 16, 22.3).
| - 'core': Kernmodule als Array (Modul => ['permissions' => [...], 'roles' => [Rolle => [Aktionen]]]).
| - 'manifests': Klassen, die App\Authorization\ModuleManifest implementieren (neue Module tragen sich hier ein).
| Nach Änderungen: php artisan permissions:sync
*/

return [
    'core' => [
        'users' => [
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'customer_admin' => ['view', 'manage'],
            ],
        ],
        'organizations' => [
            // „end“ = Vertragsende melden, Löschung prüfen und ausführen (DB-101); nur Mandantenadministratoren
            'permissions' => ['view', 'manage', 'end'],
            'roles' => [
                'tenant_admin' => ['view', 'manage', 'end'],
                'customer_admin' => ['view'],
                'site_manager' => ['view'],
                'employee' => ['view'],
                'technician' => ['view'],
                'service_lead' => ['view'],
                'read_only' => ['view'],
            ],
        ],
        // Katalog: Hersteller, Marken, Kategorien (später auch Gerätetypen und Modelle)
        'catalog' => [
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'customer_admin' => ['view'],
                'site_manager' => ['view'],
                'employee' => ['view'],
                'technician' => ['view'],
                'service_lead' => ['view', 'manage'],
                'read_only' => ['view'],
            ],
        ],
        // Standorte, Räume, Abteilungen. view_all = alle Standorte des Kunden; ohne view_all nur Standorte, für die man verantwortlich ist
        'sites' => [
            'permissions' => ['view', 'manage', 'view_all'],
            'roles' => [
                'tenant_admin' => ['view', 'manage', 'view_all'],
                'customer_admin' => ['view', 'manage', 'view_all'],
                'site_manager' => ['view', 'manage'],
                'service_lead' => ['view', 'view_all'],
                'technician' => ['view', 'view_all'],
                'employee' => ['view', 'view_all'],
                'read_only' => ['view', 'view_all'],
                'external_inspector' => ['view', 'view_all'],
            ],
        ],
        // Geräte (Geräteakte, DB-047): Anlegen/Ändern; „decommission“ = außer Betrieb nehmen
        'devices' => [
            'permissions' => ['view', 'manage', 'decommission', 'release', 'import', 'export', 'handover'],
            'roles' => [
                'tenant_admin' => ['view', 'manage', 'decommission', 'release', 'import', 'export', 'handover'],
                'customer_admin' => ['view', 'manage', 'export'],
                'site_manager' => ['view', 'manage', 'export'],
                'service_lead' => ['view', 'manage', 'decommission', 'release', 'import', 'export', 'handover'],
                'technician' => ['view', 'manage'],
                'employee' => ['view'],
                'read_only' => ['view'],
                'external_inspector' => ['view'],
            ],
        ],
        // Messmittel (DB-068): gehören dem Servicebetrieb; Kunden haben keinen Zugriff
        'instruments' => [
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'service_lead' => ['view', 'manage'],
                'technician' => ['view'],
            ],
        ],
        // Wartung (DB-067): Pläne und Termine pflegen = manage; Durchführung dokumentieren = perform
        'maintenance' => [
            'permissions' => ['view', 'manage', 'perform'],
            'roles' => [
                'tenant_admin' => ['view', 'manage', 'perform'],
                'service_lead' => ['view', 'manage', 'perform'],
                'technician' => ['view', 'perform'],
                'customer_admin' => ['view'],
                'site_manager' => ['view'],
                'employee' => ['view'],
                'read_only' => ['view'],
                'external_inspector' => ['view'],
            ],
        ],
        // Service Desk (DB-080): erfassen = create; antworten/stornieren = reply (auch Kunden); Zuweisen, Abschluss, Wiedereröffnung = manage; Arbeiten dokumentieren und bearbeiten = work
        'service' => [
            'permissions' => ['view', 'create', 'reply', 'manage', 'work'],
            'roles' => [
                'tenant_admin' => ['view', 'create', 'reply', 'manage', 'work'],
                'service_lead' => ['view', 'create', 'reply', 'manage', 'work'],
                'technician' => ['view', 'create', 'reply', 'work'],
                'customer_admin' => ['view', 'create', 'reply'],
                'site_manager' => ['view', 'create', 'reply'],
                'employee' => ['view', 'create', 'reply'],
                'read_only' => ['view'],
            ],
        ],
        // Garantien (DB-086): verwalten = erfassen, verlängern, Garantiefälle dokumentieren
        'warranties' => [
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'service_lead' => ['view', 'manage'],
                'technician' => ['view'],
                'customer_admin' => ['view'],
                'site_manager' => ['view'],
                'employee' => ['view'],
                'read_only' => ['view'],
            ],
        ],
        // KI-Übersetzung auf Anforderung (DB-095); zusätzlich nur nutzbar bei Lizenz, Freigabe und Zustimmung des Mandanten
        'translations' => [
            'permissions' => ['use'],
            'roles' => [
                'tenant_admin' => ['use'], 'service_lead' => ['use'], 'technician' => ['use'], 'customer_admin' => ['use'], 'site_manager' => ['use'], 'employee' => ['use'],
            ],
        ],
        // Dokumentenzentrum (DB-055): Hochladen/Fassungen/Eigenschaften = manage; Sichtbarkeit zusätzlich über content.view_internal
        'documents' => [
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'customer_admin' => ['view', 'manage'],
                'site_manager' => ['view', 'manage'],
                'service_lead' => ['view', 'manage'],
                'technician' => ['view', 'manage'],
                'employee' => ['view'],
                'read_only' => ['view'],
                'external_inspector' => ['view'],
            ],
        ],
        'roles' => [
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'customer_admin' => ['view'],
            ],
        ],
        'audit' => [
            'permissions' => ['view'],
            'roles' => [
                'tenant_admin' => ['view'],
                'customer_admin' => ['view'],
            ],
        ],
        'settings' => [
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'customer_admin' => ['view'],
            ],
        ],
        // Sichtbarkeit: interne Inhalte sieht nur, wer content.view_internal besitzt (Servicenähe)
        'content' => [
            'permissions' => ['view_internal'],
            'roles' => [
                'tenant_admin' => ['view_internal'],
                'service_lead' => ['view_internal'],
                'technician' => ['view_internal'],
            ],
        ],
        'support' => [
            'permissions' => ['grant'],
            'roles' => ['tenant_admin' => ['grant']],
        ],
        'platform' => [
            'permissions' => ['manage_tenants', 'request_support'],
            'roles' => ['system_admin' => ['manage_tenants', 'request_support']],
        ],
    ],

    'manifests' => [
        // z. B. App\Modules\Devices\DevicesManifest::class
    ],
];

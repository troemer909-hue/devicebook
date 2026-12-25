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
            'permissions' => ['view', 'manage'],
            'roles' => [
                'tenant_admin' => ['view', 'manage'],
                'customer_admin' => ['view'],
                'site_manager' => ['view'],
                'employee' => ['view'],
                'technician' => ['view'],
                'service_lead' => ['view'],
                'read_only' => ['view'],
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

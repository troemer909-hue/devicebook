<?php

/** Modulverwaltung (DB-022/023). */
return [
    'attribute' => 'module',
    'unknown' => 'This module does not exist.',
    'core' => 'Core modules are always active and cannot be changed.',
    'not_licensed' => 'The module “:module” is not covered by your license, or the license has expired.',
    'service_only' => 'This module is only available to service organizations, not in own operation.',
    'missing_dependencies' => 'These modules must be enabled first: :modules.',
    'has_dependents' => 'The module is still needed by: :modules. Please disable those first.',
    'names' => [
        'users' => 'Users',
        'organizations' => 'Customers',
        'roles' => 'Roles',
        'audit' => 'Log',
        'settings' => 'Settings',
        'content' => 'Content',
        'support' => 'Support access',
        'platform' => 'Platform administration',
    ],
    'reasons' => [
        'not_licensed' => 'Not licensed',
        'service_only' => 'Service organizations only',
        'missing_dependencies' => 'Dependencies missing',
    ],
];

<?php

return [
    'unknown_kind' => 'Unbekannte Art: :kind',
    'cannot_disable' => 'Diese Frist kann nicht ausgeschaltet werden.',
    'out_of_range' => 'Erlaubt sind :min bis :max Tage.',
    'grace_range' => 'Die Auslaufphase muss :min bis :max Tage betragen.',
    'already_ending' => 'Das Vertragsende ist bereits gemeldet.',
    'not_ending' => 'Für diesen Kunden ist kein Vertragsende gemeldet.',
    'needs_all_customers' => 'Die Löschung erfordert Zugriff auf alle Kunden.',
    'grace_running' => 'Die Auslaufphase läuft bis :date. Bis dahin sind nur Lesen und Export möglich.',
    'confirm_mismatch' => 'Der eingegebene Name stimmt nicht mit dem Kundennamen überein.',
    'blocked' => 'Die Löschung ist gesperrt, solange laufende Vorgänge, Garantien oder aktive Geräte bestehen.',
    'deleted_user' => 'Gelöschter Benutzer',
    'read_only' => 'Dieser Kunde befindet sich in der Auslaufphase: nur Lesen und Export.',
    'blockers' => [
        'open_service_requests' => 'Offene Serviceanfragen',
        'open_warranty_claims' => 'Offene Garantiefälle',
        'running_warranties' => 'Laufende Garantien',
        'active_devices' => 'Aktive Geräte (übergeben oder außer Betrieb nehmen)',
    ],
];

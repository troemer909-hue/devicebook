<?php

/*
 * Aufbewahrung von Betriebsdaten (DB-101, Konzept 17.5). Alle Werte sind konfigurierbare Voreinstellungen, KEINE rechtliche Festlegung:
 * Fristen für Fachunterlagen (Berichte, Nachweise, Dokumente) legt der Betreiber mit Datenschutzbeauftragten fest, bis dahin gibt es dafür keine automatische Löschung.
 * Je Mandant überschreibbar über die Einstellung „retention“ (nur innerhalb der Grenzen min/max).
 */
return [
    'kinds' => [
        // Art => [Voreinstellung in Tagen (null = aus), kleinster erlaubter Wert, größter erlaubter Wert]
        'notifications' => ['days' => 90, 'min' => 30, 'max' => 730],
        'notification_log' => ['days' => 180, 'min' => 30, 'max' => 730],
        'integration_log' => ['days' => 180, 'min' => 30, 'max' => 730],
        'translations' => ['days' => 365, 'min' => 30, 'max' => 1825],
        'temporary_access' => ['days' => 365, 'min' => 30, 'max' => 1825],
        // Abgeschlossene Serviceanfragen samt Nachrichten und Anhängen; Voreinstellung aus (Fachentscheidung offen)
        'service_requests' => ['days' => null, 'min' => 365, 'max' => 7300],
    ],
    // Frist zwischen Vertragsende und möglicher Löschung eines Kunden (Tage)
    'grace_days' => ['default' => 90, 'min' => 30, 'max' => 365],
];

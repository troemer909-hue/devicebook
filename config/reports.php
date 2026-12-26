<?php

use App\Reports\DeviceSheetReport;
use App\Reports\InspectionReport;
use App\Reports\MaintenanceReport;
use App\Reports\ServiceReport;

/*
| PDF-Protokolle (DB-073). Protokolltypen: Schlüssel => Klasse (ReportDefinition). Wartungs- (DB-074) und Prüfprotokoll (DB-075) beziehen sich
| auf eine abgeschlossene Aufgabe.
*/
return [
    'types' => [
        'device_sheet' => DeviceSheetReport::class,
        'maintenance_report' => MaintenanceReport::class,
        'inspection_report' => InspectionReport::class,
        'service_report' => ServiceReport::class,
    ],
];

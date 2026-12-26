<?php

use App\Reports\DeviceSheetReport;

/*
| PDF-Protokolle (DB-073). Protokolltypen: Schlüssel => Klasse (ReportDefinition). Weitere Typen (Wartungs- und Prüfprotokoll) folgen
| mit DB-074/075.
*/
return [
    'types' => [
        'device_sheet' => DeviceSheetReport::class,
    ],
];

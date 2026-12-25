<?php

namespace App\Documents\Scan;

interface VirusScanner
{
    /** Prüft den Dateiinhalt. Darf nie „clean“ melden, wenn die Prüfung nicht durchgeführt werden konnte. */
    public function scan(string $absolutePath): ScanResult;
}

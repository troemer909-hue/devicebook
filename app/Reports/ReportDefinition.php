<?php

namespace App\Reports;

use App\Models\Device;
use Illuminate\Database\Eloquent\Model;

/** Ein Protokolltyp (z. B. Wartungs- oder Prüfprotokoll): findet den Gegenstand und baut daraus das Dokument für die PDF-Engine. */
interface ReportDefinition
{
    /** Gegenstand des Protokolls; nicht auffindbar oder nicht abgeschlossen: null. Läuft im Mandantenkontext der Anfrage. */
    public function subject(string $subjectId): ?Model;

    public function device(Model $subject): Device;

    /** Baut das Dokument in der gewünschten Sprache. Muss deterministisch sein (keine aktuelle Zeit, keine Zufallswerte). */
    public function build(Model $subject, string $locale): ReportDocument;
}

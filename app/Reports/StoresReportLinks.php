<?php

namespace App\Reports;

use App\Models\Report;
use Illuminate\Database\Eloquent\Model;

/** Protokolltypen, die ihr fertiges PDF zusätzlich an anderer Stelle auffindbar machen (z. B. im Service-Vorgang) und eine eigene Standardsichtbarkeit haben. */
interface StoresReportLinks
{
    public function defaultVisibility(): string;

    public function stored(Model $subject, Report $report): void;
}

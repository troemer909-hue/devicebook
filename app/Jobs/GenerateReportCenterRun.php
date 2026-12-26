<?php

namespace App\Jobs;

use App\Exports\ReportCenter;
use App\Models\ExportRun;

/** Erzeugt eine Auswertung des Berichtscenters (idempotent; ein fertiger oder laufender Lauf wird nicht erneut gebaut). */
class GenerateReportCenterRun extends TenantJob
{
    public int $timeout = 900;

    public function __construct(public readonly string $runId)
    {
        parent::__construct();
    }

    public function idempotencyKey(): string
    {
        return static::class.':'.$this->runId;
    }

    public function handle(ReportCenter $center): void
    {
        $center->process(ExportRun::query()->findOrFail($this->runId));
    }
}

<?php

namespace App\Jobs;

use App\Models\Report;
use App\Reports\ReportManager;

/** Erzeugt das PDF eines Protokollauftrags (idempotent: nur wartende Aufträge werden bearbeitet). */
class GenerateReport extends TenantJob
{
    public int $timeout = 300;

    public function __construct(public readonly string $reportId)
    {
        parent::__construct();
    }

    public function idempotencyKey(): string
    {
        return static::class.':'.$this->reportId;
    }

    public function handle(ReportManager $reports): void
    {
        $reports->process(Report::query()->findOrFail($this->reportId));
    }
}

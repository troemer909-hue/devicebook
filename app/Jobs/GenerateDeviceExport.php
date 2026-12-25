<?php

namespace App\Jobs;

use App\Exports\ExportManager;
use App\Models\ExportRun;

/** Erzeugt die CSV eines Geräte-Exports (idempotent). */
class GenerateDeviceExport extends TenantJob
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

    public function handle(ExportManager $exports): void
    {
        $exports->process(ExportRun::query()->findOrFail($this->runId));
    }
}

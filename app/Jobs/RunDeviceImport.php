<?php

namespace App\Jobs;

use App\Imports\ImportProcessor;
use App\Models\ImportRun;

/** Führt einen Geräte-Import (Probelauf oder echt) im Hintergrund aus. */
class RunDeviceImport extends TenantJob
{
    public int $timeout = 1800;

    public function __construct(public readonly string $runId, public readonly bool $dry)
    {
        parent::__construct();
    }

    public function idempotencyKey(): string
    {
        return static::class.':'.$this->runId;
    }

    public function handle(ImportProcessor $processor): void
    {
        $processor->run(ImportRun::query()->findOrFail($this->runId), $this->dry);
    }
}

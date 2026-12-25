<?php

namespace App\Jobs;

use App\Catalog\Migration\TypeMigrator;
use App\Models\TypeMigrationRun;
use Throwable;

/** Führt einen Migrationslauf aus (Probelauf oder Ausführung). Idempotent: ein abgeschlossener Lauf wird nicht wiederholt. */
class RunTypeMigration extends TenantJob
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

    public function handle(TypeMigrator $migrator): void
    {
        $migrator->process(TypeMigrationRun::query()->findOrFail($this->runId));
    }

    public function failed(Throwable $e): void
    {
        parent::failed($e);
    }
}

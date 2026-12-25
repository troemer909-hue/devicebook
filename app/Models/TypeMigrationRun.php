<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Lauf einer Typversions-Migration (Probelauf oder Ausführung) mit Bericht (Konzept 6.2). */
class TypeMigrationRun extends Model
{
    use BelongsToTenant, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'device_type_id', 'target_version_id', 'mode', 'status', 'device_ids', 'initiated_by_user_id', 'initiated_by_name', 'total', 'migrated', 'incomplete', 'failed', 'report', 'error', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['device_ids' => 'array', 'report' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}

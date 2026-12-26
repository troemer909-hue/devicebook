<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Fassung eines Prüfergebnisses; wird nie überschrieben (Konzept 9). */
class ResultVersion extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'maintenance_task_id', 'version', 'result', 'results', 'measurements', 'findings', 'reason', 'created_by'];

    protected static function booted(): void
    {
        static::updating(function (self $v) {
            if (array_diff(array_keys($v->getDirty()), ['organization_id', 'updated_at']) !== []) {
                throw new LogicException('Eine Ergebnisfassung ist unveränderlich; eine Korrektur ist eine neue Fassung.');
            }
        });
        static::deleting(function () {
            throw new LogicException('Ergebnisfassungen werden nicht gelöscht.');
        });
    }

    protected function casts(): array
    {
        return ['results' => 'array', 'measurements' => 'array', 'findings' => 'array'];
    }
}

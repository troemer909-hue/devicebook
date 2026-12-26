<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Mangel einer Prüfung. Beschreibung und Schwere sind nach dem Erfassen unveränderlich; nur die Erledigung kommt hinzu. */
class Finding extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'maintenance_task_id', 'follow_up_task_id', 'severity', 'description', 'status', 'resolved_on', 'resolution'];

    protected static function booted(): void
    {
        static::updating(function (self $f) {
            if (array_diff(array_keys($f->getDirty()), ['status', 'resolved_on', 'resolution', 'follow_up_task_id', 'organization_id', 'updated_at']) !== []) {
                throw new LogicException('Ein erfasster Mangel ist unveränderlich; nur die Erledigung wird ergänzt.');
            }
        });
        static::deleting(function () {
            throw new LogicException('Mängel werden nicht gelöscht.');
        });
    }

    protected function casts(): array
    {
        return ['resolved_on' => 'date:Y-m-d'];
    }
}

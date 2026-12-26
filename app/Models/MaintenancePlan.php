<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Wartungsplan: ein Gerät folgt einer Fristanforderung (optional mit eigenem Intervall und Checkliste). Aus dem Plan entstehen die Aufgaben. */
class MaintenancePlan extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = [
        'tenant_id', 'organization_id', 'device_id', 'deadline_requirement_id', 'checklist_id', 'assignee_id', 'interval_time_value', 'interval_time_unit', 'interval_counter',
        'interval_reason', 'kind', 'inspection_type_id', 'active', 'last_done_on', 'last_done_counter', 'last_due_on', 'notes',
    ];

    protected function casts(): array
    {
        return ['active' => 'bool', 'last_done_on' => 'date:Y-m-d', 'last_due_on' => 'date:Y-m-d', 'last_done_counter' => 'float', 'interval_counter' => 'float'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(DeadlineRequirement::class, 'deadline_requirement_id');
    }

    public function hasOwnInterval(): bool
    {
        return $this->interval_time_value !== null || $this->interval_counter !== null;
    }
}

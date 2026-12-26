<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Wartungsaufgabe. Fälligkeit stammt aus der Regel; der geplante Termin (planned_for) ändert sie nie (Konzept 6.3). Erledigte Aufgaben bleiben erhalten. */
class MaintenanceTask extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = [
        'tenant_id', 'organization_id', 'device_id', 'maintenance_plan_id', 'rule_version_id', 'checklist_version_id', 'title', 'status', 'open_key', 'due_on', 'due_counter',
        'planned_for', 'planned_note', 'assignee_id', 'completed_on', 'completed_by', 'counter_at_completion', 'kind', 'inspection_type_id', 'result', 'measurements', 'results', 'has_deviations', 'note', 'service_request_id',
    ];

    protected array $auditExclude = ['results', 'measurements'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date:Y-m-d', 'planned_for' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d', 'due_counter' => 'float', 'counter_at_completion' => 'float',
            'results' => 'array', 'measurements' => 'array', 'has_deviations' => 'bool',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePlan::class, 'maintenance_plan_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}

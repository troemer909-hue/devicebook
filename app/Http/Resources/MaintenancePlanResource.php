<?php

namespace App\Http\Resources;

use App\Maintenance\MaintenanceManager;
use App\Models\MaintenancePlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenancePlan */
class MaintenancePlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $r = app(MaintenanceManager::class)->evaluate($this->resource);

        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'deadline_requirement_id' => $this->deadline_requirement_id, 'requirement_name' => $this->requirement?->name, 'checklist_id' => $this->checklist_id,
            'assignee_id' => $this->assignee_id, 'active' => $this->active, 'notes' => $this->notes, 'content_language' => $this->content_language->value,
            'interval' => ['time_value' => $this->interval_time_value, 'time_unit' => $this->interval_time_unit, 'counter' => $this->interval_counter, 'reason' => $this->interval_reason, 'individual' => $this->hasOwnInterval()],
            'last_done_on' => $this->last_done_on?->toDateString(), 'last_done_counter' => $this->last_done_counter,
            'deadline' => ['status' => $r->status->value, 'due_date' => $r->dueDate, 'days_remaining' => $r->daysRemaining, 'due_counter' => $r->dueCounter, 'reason' => $r->reason],
        ];
    }
}

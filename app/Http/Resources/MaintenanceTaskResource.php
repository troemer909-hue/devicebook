<?php

namespace App\Http\Resources;

use App\Models\MaintenanceTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceTask */
class MaintenanceTaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'maintenance_plan_id' => $this->maintenance_plan_id, 'title' => $this->title, 'status' => $this->status,
            'due_on' => $this->due_on?->toDateString(), 'due_counter' => $this->due_counter, 'overdue' => $this->isOpen() && $this->due_on !== null && $this->due_on->isBefore(today()),
            'planned_for' => $this->planned_for?->toDateString(), 'planned_note' => $this->planned_note, 'assignee_id' => $this->assignee_id, 'checklist_version_id' => $this->checklist_version_id,
            'completed_on' => $this->completed_on?->toDateString(), 'counter_at_completion' => $this->counter_at_completion, 'has_deviations' => $this->has_deviations, 'results' => $this->results, 'note' => $this->note,
        ];
    }
}

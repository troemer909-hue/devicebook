<?php

namespace App\Http\Resources;

use App\Models\Finding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Finding */
class FindingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'maintenance_task_id' => $this->maintenance_task_id, 'follow_up_task_id' => $this->follow_up_task_id, 'severity' => $this->severity,
            'description' => $this->description, 'status' => $this->status, 'resolved_on' => $this->resolved_on?->toDateString(), 'resolution' => $this->resolution, 'content_language' => $this->content_language->value,
        ];
    }
}

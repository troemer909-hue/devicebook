<?php

namespace App\Http\Resources;

use App\Exports\VisibleFieldKeys;
use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Device */
class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'organization_name' => $this->whenLoaded('organization', fn () => $this->organization->name),
            'site_id' => $this->site_id,
            'site_name' => $this->whenLoaded('site', fn () => $this->site?->name),
            'room_id' => $this->room_id,
            'department_id' => $this->department_id,
            'device_type_id' => $this->device_type_id,
            'device_type_name' => $this->whenLoaded('type', fn () => $this->type->name),
            'device_type_version_id' => $this->device_type_version_id,
            'device_model_id' => $this->device_model_id,
            'device_model_name' => $this->whenLoaded('model', fn () => $this->model?->name),
            'model_revision_id' => $this->model_revision_id,
            'manufacturer_id' => $this->manufacturer_id,
            'manufacturer_name' => $this->whenLoaded('manufacturer', fn () => $this->manufacturer?->name),
            'name' => $this->name,
            'serial_number' => $this->serial_number,
            'inventory_number' => $this->inventory_number,
            'purchased_on' => $this->purchased_on?->toDateString(),
            'commissioned_on' => $this->commissioned_on?->toDateString(),
            'operating_status' => $this->operating_status->value,
            // Nur Felder, die der Benutzer sehen darf (interne Felder bleiben Kunden verborgen)
            'values' => (object) VisibleFieldKeys::filter($request->user(), $this->device_type_version_id, $this->field_values),
            'incomplete' => $this->incomplete,
            'decommissioned_on' => $this->decommissioned_on?->toDateString(),
            'decommission_reason' => $this->decommission_reason,
            'content_language' => $this->content_language->value,
            'assignments' => $this->whenLoaded('assignments', fn () => $this->assignments->map(fn ($a) => [
                'site_id' => $a->site_id, 'room_id' => $a->room_id, 'department_id' => $a->department_id, 'valid_from' => $a->valid_from->toIso8601String(), 'valid_until' => $a->valid_until?->toIso8601String(),
            ])),
            'status_events' => $this->whenLoaded('statusEvents', fn () => $this->statusEvents->map(fn ($e) => [
                'status' => $e->status->value, 'previous_status' => $e->previous_status?->value, 'reason' => $e->reason, 'source_type' => $e->source_type, 'source_id' => $e->source_id, 'user_name' => $e->user_name, 'occurred_at' => $e->occurred_at->toIso8601String(),
            ])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

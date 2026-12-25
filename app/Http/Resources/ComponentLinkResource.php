<?php

namespace App\Http\Resources;

use App\Models\DeviceComponentLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceComponentLink */
class ComponentLinkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'parent_device_id' => $this->parent_device_id, 'child_device_id' => $this->child_device_id,
            'child_name' => $this->whenLoaded('child', fn () => $this->child->name), 'child_serial_number' => $this->whenLoaded('child', fn () => $this->child->serial_number),
            'label' => $this->label, 'attached_at' => $this->attached_at->toIso8601String(), 'detached_at' => $this->detached_at?->toIso8601String(),
            'detach_reason' => $this->detach_reason, 'replaced_by_link_id' => $this->replaced_by_link_id, 'active' => $this->isActive(),
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Enums\Visibility;
use App\Models\DeviceTypeVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceTypeVersion */
class DeviceTypeVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'device_type_id' => $this->device_type_id,
            'version' => $this->version,
            'status' => $this->status->value,
            'source' => $this->source,
            'notes' => $this->notes,
            'approved_by' => $this->approved_by_name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'withdrawn_at' => $this->withdrawn_at?->toIso8601String(),
            'is_global' => $this->isGlobal(),
            'fields' => $this->whenLoaded('fields', fn () => FieldDefinitionResource::collection($this->fields->filter(fn ($f) => $f->visibility === Visibility::CustomerVisible || $request->user()?->hasPermission('content.view_internal')))->resolve()),
            'groups' => $this->whenLoaded('groups', fn () => $this->groups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'sort_order' => $g->sort_order, 'content_language' => $g->contentLanguage()->value])->values()),
        ];
    }
}

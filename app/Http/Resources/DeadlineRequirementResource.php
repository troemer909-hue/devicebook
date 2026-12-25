<?php

namespace App\Http\Resources;

use App\Models\DeadlineRequirement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeadlineRequirement */
class DeadlineRequirementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
            'device_type_id' => $this->device_type_id,
            'device_model_id' => $this->device_model_id,
            'description' => $this->description,
            'is_global' => $this->isGlobal(),
            'editable' => ! $this->isGlobal(),
            'derived_from_id' => $this->derived_from_id,
            'content_language' => $this->contentLanguage()->value,
            'versions' => $this->whenLoaded('versions', fn () => $this->versions->map(fn ($v) => DeadlineRuleVersionResource::make($v)->resolve())->values()),
        ];
    }
}

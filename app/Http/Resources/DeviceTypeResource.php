<?php

namespace App\Http\Resources;

use App\Models\DeviceType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceType */
class DeviceTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'category_id' => $this->category_id,
            'is_global' => $this->isGlobal(),
            'editable' => ! $this->isGlobal(),
            'derived_from_id' => $this->derived_from_id,
            'content_language' => $this->contentLanguage()->value,
            'versions' => $this->whenLoaded('versions', fn () => DeviceTypeVersionResource::collection($this->versions)->resolve()),
        ];
    }
}

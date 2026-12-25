<?php

namespace App\Http\Resources;

use App\Models\DeviceModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceModel */
class DeviceModelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'manufacturer_id' => $this->manufacturer_id,
            'brand_id' => $this->brand_id,
            'device_type_id' => $this->device_type_id,
            'article_number' => $this->article_number,
            'description' => $this->description,
            'is_global' => $this->isGlobal(),
            'editable' => ! $this->isGlobal(),
            'derived_from_id' => $this->derived_from_id,
            'content_language' => $this->contentLanguage()->value,
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'article_number' => $v->article_number, 'notes' => $v->notes])->values()),
            'revisions' => $this->whenLoaded('revisions', fn () => $this->revisions->map(fn ($r) => ['id' => $r->id, 'revision' => $r->revision, 'status' => $r->status->value])->values()),
        ];
    }
}

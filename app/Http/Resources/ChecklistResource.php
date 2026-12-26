<?php

namespace App\Http\Resources;

use App\Models\Checklist;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Checklist */
class ChecklistResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'device_type_id' => $this->device_type_id, 'device_model_id' => $this->device_model_id, 'kind' => $this->kind, 'name' => $this->name, 'description' => $this->description,
            'content_language' => $this->content_language->value,
            'versions' => $this->versions->map(fn ($v) => ['id' => $v->id, 'version' => $v->version, 'status' => $v->status->value, 'approved_at' => $v->approved_at?->toIso8601String()])->values(),
        ];
    }
}

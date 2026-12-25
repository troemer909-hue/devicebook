<?php

namespace App\Http\Resources;

use App\Models\ModelRevision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ModelRevision */
class ModelRevisionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'device_model_id' => $this->device_model_id,
            'revision' => $this->revision,
            'status' => $this->status->value,
            'device_type_version_id' => $this->device_type_version_id,
            'valid_from' => $this->valid_from?->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'serial_from' => $this->serial_from,
            'serial_to' => $this->serial_to,
            'scope_note' => $this->scope_note,
            'technical_data' => $this->technical_data ?? (object) [],
            'template_ids' => $this->template_ids ?? [],
            'source' => $this->source,
            'notes' => $this->notes,
            'approved_by' => $this->approved_by_name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'withdrawn_at' => $this->withdrawn_at?->toIso8601String(),
            'is_global' => $this->isGlobal(),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn ($d) => ModelDocumentResource::make($d)->resolve())->values()),
        ];
    }
}

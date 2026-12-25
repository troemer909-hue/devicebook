<?php

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Document */
class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $versions = $this->resource->relationLoaded('versions') ? $this->versions : collect();
        $latest = $versions->first();
        $current = $versions->firstWhere('id', $this->current_version_id);

        return [
            'id' => $this->id, 'title' => $this->title, 'document_type' => $this->document_type, 'visibility' => $this->visibility->value,
            'content_language' => $this->content_language?->value, 'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
            'current_version' => $current ? new DocumentVersionResource($current) : null,
            // jüngster Upload, falls noch nicht freigegeben (Scan läuft oder Befund)
            'pending_version' => $latest && $latest->id !== $this->current_version_id && $latest->version_no > ($current?->version_no ?? 0) ? new DocumentVersionResource($latest) : null,
            'versions' => DocumentVersionResource::collection($versions),
        ];
    }
}

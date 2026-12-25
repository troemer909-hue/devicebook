<?php

namespace App\Http\Resources;

use App\Models\DocumentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DocumentVersion */
class DocumentVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'version_no' => $this->version_no, 'original_name' => $this->original_name, 'mime' => $this->mime, 'size' => $this->size, 'sha256' => $this->sha256,
            'scan_status' => $this->scan_status, 'scan_detail' => $this->scan_status === 'clean' ? null : $this->scan_detail, 'scanned_at' => $this->scanned_at?->toIso8601String(),
            'downloadable' => $this->isDeliverable(), 'previewable' => $this->isDeliverable() && in_array($this->mime, (array) config('documents.previewable'), true),
            'note' => $this->note, 'uploaded_by_name' => $this->uploaded_by_name, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

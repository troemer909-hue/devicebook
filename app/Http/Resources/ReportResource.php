<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Report */
class ReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'report_type' => $this->report_type, 'subject_id' => $this->subject_id, 'locale' => $this->locale, 'visibility' => $this->visibility,
            'status' => $this->status, 'pdf_sha256' => $this->pdf_sha256, 'document_id' => $this->document_id, 'document_version_id' => $this->document_version_id,
            'error' => $this->error, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

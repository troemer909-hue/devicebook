<?php

namespace App\Http\Resources;

use App\Models\ImportRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ImportRun */
class ImportRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'organization_id' => $this->organization_id, 'device_type_id' => $this->device_type_id, 'original_name' => $this->original_name,
            'source_encoding' => $this->source_encoding, 'delimiter' => $this->delimiter === "\t" ? 'tab' : $this->delimiter, 'columns' => $this->columns, 'sample' => $this->sample, 'mapping' => $this->mapping ?? (object) [],
            'status' => $this->status, 'last_mode' => $this->last_mode, 'total_rows' => $this->total_rows, 'processed' => $this->processed, 'created_count' => $this->created_count,
            'failed_count' => $this->failed_count, 'error_sample' => $this->error_sample ?? [], 'has_report' => $this->report_path !== null, 'error' => $this->error,
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

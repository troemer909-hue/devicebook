<?php

namespace App\Http\Resources;

use App\Models\LabelBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LabelBatch */
class LabelBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'status' => $this->status, 'layout' => $this->layout, 'mode' => $this->mode, 'total' => $this->total, 'printed' => $this->printed,
            'skipped' => $this->skipped ?? [], 'error' => $this->error, 'created_by_name' => $this->created_by_name, 'file_size' => $this->file_size,
            'expires_at' => $this->expires_at?->toIso8601String(), 'downloadable' => $this->status === 'done' && $this->file_path !== null && ! $this->isExpired(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

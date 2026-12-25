<?php

namespace App\Http\Resources;

use App\Models\ExportRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ExportRun */
class ExportRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'status' => $this->status, 'total' => $this->total, 'columns' => $this->columns, 'error' => $this->error, 'file_size' => $this->file_size,
            'expires_at' => $this->expires_at?->toIso8601String(), 'downloadable' => $this->status === 'done' && $this->file_path !== null && ! $this->isExpired(),
            'created_by_name' => $this->created_by_name, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

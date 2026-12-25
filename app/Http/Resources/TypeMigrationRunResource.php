<?php

namespace App\Http\Resources;

use App\Models\TypeMigrationRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TypeMigrationRun */
class TypeMigrationRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'device_type_id' => $this->device_type_id,
            'target_version_id' => $this->target_version_id,
            'mode' => $this->mode,
            'status' => $this->status,
            'total' => $this->total,
            'migrated' => $this->migrated,
            'incomplete' => $this->incomplete,
            'failed' => $this->failed,
            'initiated_by' => $this->initiated_by_name,
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'error' => $this->error,
            'report' => $this->when($request->route('run') !== null, fn () => $this->report ?? []),
        ];
    }
}

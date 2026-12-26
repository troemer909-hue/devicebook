<?php

namespace App\Http\Resources;

use App\Models\ResultVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResultVersion */
class ResultVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'maintenance_task_id' => $this->maintenance_task_id, 'version' => $this->version, 'result' => $this->result, 'results' => $this->results, 'measurements' => $this->measurements,
            'findings' => $this->findings, 'reason' => $this->reason, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

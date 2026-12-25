<?php

namespace App\Http\Resources;

use App\Models\DeadlineRuleVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeadlineRuleVersion */
class DeadlineRuleVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'deadline_requirement_id' => $this->deadline_requirement_id,
            'version' => $this->version,
            'status' => $this->status->value,
            'is_global' => $this->isGlobal(),
            ...$this->only(['time_value', 'time_unit', 'counter_field_key', 'counter_interval', 'reference', 'tolerance_value', 'tolerance_unit', 'tolerance_source', 'warn_days', 'warn_counter', 'source_kind', 'source_text', 'country', 'notes']),
            'interval_type' => $this->interval_type->value,
            'approved_by' => $this->approved_by_name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'withdrawn_at' => $this->withdrawn_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Models\SupportAccessGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportAccessGrant */
class SupportAccessGrantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->effectiveStatus()->value,
            'requested_by' => $this->requested_by_name,
            'reason' => $this->reason,
            'ticket' => $this->ticket,
            'duration_minutes' => $this->duration_minutes,
            'requested_at' => $this->requested_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Models\CounterReading;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CounterReading */
class CounterReadingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'counter_key' => $this->counter_key, 'value' => $this->value, 'read_on' => $this->read_on->toDateString(), 'source' => $this->source,
            'is_correction' => $this->is_correction, 'note' => $this->note, 'content_language' => $this->content_language->value, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

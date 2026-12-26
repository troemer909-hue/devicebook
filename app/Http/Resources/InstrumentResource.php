<?php

namespace App\Http\Resources;

use App\Instruments\InstrumentManager;
use App\Models\MeasuringInstrument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MeasuringInstrument */
class InstrumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'manufacturer' => $this->manufacturer, 'serial_number' => $this->serial_number, 'inventory_number' => $this->inventory_number, 'device_id' => $this->device_id,
            'calibration_interval_months' => $this->calibration_interval_months, 'warn_days' => $this->warn_days, 'retired_on' => $this->retired_on?->toDateString(), 'notes' => $this->notes,
            'content_language' => $this->content_language->value, 'calibration' => app(InstrumentManager::class)->status($this->resource),
        ];
    }
}

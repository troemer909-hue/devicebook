<?php

namespace App\Http\Resources;

use App\Models\Calibration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Calibration */
class CalibrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'measuring_instrument_id' => $this->measuring_instrument_id, 'calibrated_on' => $this->calibrated_on->toDateString(), 'valid_until' => $this->valid_until->toDateString(),
            'result' => $this->result, 'certificate_number' => $this->certificate_number, 'laboratory' => $this->laboratory, 'document_id' => $this->document_id, 'note' => $this->note,
        ];
    }
}

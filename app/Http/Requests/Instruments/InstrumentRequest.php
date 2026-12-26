<?php

namespace App\Http\Requests\Instruments;

use Illuminate\Foundation\Http\FormRequest;

class InstrumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $req = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:160'], 'manufacturer' => ['nullable', 'string', 'max:160'], 'serial_number' => ['nullable', 'string', 'max:120'], 'inventory_number' => ['nullable', 'string', 'max:120'],
            'device_id' => ['nullable', 'uuid'], 'calibration_interval_months' => ['sometimes', 'integer', 'min:1', 'max:120'], 'warn_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

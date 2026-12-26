<?php

namespace App\Http\Requests\Maintenance;

use Illuminate\Foundation\Http\FormRequest;

class MaintenanceCompleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'completed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'counter_value' => ['nullable', 'numeric', 'min:0'],
            'results' => ['nullable', 'array'],
            'instrument_ids' => ['nullable', 'array', 'max:20'],
            'instrument_ids.*' => ['uuid'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

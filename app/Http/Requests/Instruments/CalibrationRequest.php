<?php

namespace App\Http\Requests\Instruments;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalibrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'calibrated_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'valid_until' => ['nullable', 'date_format:Y-m-d'], 'result' => ['required', Rule::in(['passed', 'adjusted', 'failed'])],
            'certificate_number' => ['nullable', 'string', 'max:120'], 'laboratory' => ['nullable', 'string', 'max:160'], 'document_id' => ['nullable', 'uuid'], 'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

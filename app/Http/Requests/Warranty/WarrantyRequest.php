<?php

namespace App\Http\Requests\Warranty;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WarrantyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(['manufacturer', 'dealer', 'other'])], 'provider' => ['nullable', 'string', 'max:200'], 'starts_on' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'required_without:duration_months'], 'duration_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'warn_days' => ['nullable', 'integer', 'min:0', 'max:730'], 'terms' => ['nullable', 'string', 'max:5000'], 'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

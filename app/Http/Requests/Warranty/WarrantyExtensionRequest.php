<?php

namespace App\Http\Requests\Warranty;

use Illuminate\Foundation\Http\FormRequest;

class WarrantyExtensionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['new_ends_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:1000']];
    }
}

<?php

namespace App\Http\Requests\Warranty;

use Illuminate\Foundation\Http\FormRequest;

class WarrantyClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reported_on' => ['required', 'date_format:Y-m-d'], 'description' => ['required', 'string', 'max:5000'], 'service_request_id' => ['nullable', 'uuid']];
    }
}

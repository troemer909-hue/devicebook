<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::in(array_keys((array) config('licenses.plans')))],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:60'],
        ];
    }

    public function attributes(): array
    {
        return ['plan' => __('tenants.attribute_plan')];
    }
}

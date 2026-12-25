<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResponsibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::in(['all', 'assigned'])],
            'organization_ids' => ['present', 'array', 'max:500'],
            'organization_ids.*' => ['uuid', 'distinct'],
        ];
    }

    public function attributes(): array
    {
        return ['organization_ids' => __('organizations.attribute_ids')];
    }
}

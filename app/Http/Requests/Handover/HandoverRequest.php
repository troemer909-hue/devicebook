<?php

namespace App\Http\Requests\Handover;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_organization_id' => ['required', 'uuid'],
            'handover_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', Rule::in(config('handover.reasons'))],
            'site_id' => ['required', 'uuid'], 'room_id' => ['nullable', 'uuid'], 'department_id' => ['nullable', 'uuid'],
            'categories' => ['nullable', 'array'], 'categories.*' => ['boolean'],
            'open_items' => ['nullable', Rule::in(['block', 'transfer'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

<?php

namespace App\Http\Requests\Maintenance;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaintenancePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'deadline_requirement_id' => $create ? ['required', 'uuid'] : ['prohibited'],
            'inspection_type_id' => ['nullable', 'uuid'],
            'checklist_id' => ['nullable', 'uuid'],
            'assignee_id' => ['nullable', 'uuid'],
            'active' => $create ? ['prohibited'] : ['sometimes', 'boolean'],
            'interval_time_value' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'interval_time_unit' => ['nullable', Rule::in(['days', 'months', 'years'])],
            'interval_counter' => ['nullable', 'numeric', 'min:0'],
            'interval_reason' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

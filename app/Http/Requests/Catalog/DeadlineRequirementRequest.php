<?php

namespace App\Http\Requests\Catalog;

use App\Enums\IntervalType;
use App\Enums\Locale;
use App\Models\DeadlineRequirement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeadlineRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:160'],
            'kind' => [$create ? 'required' : 'prohibited', Rule::in(DeadlineRequirement::KINDS)],
            'device_type_id' => $create ? ['required', 'uuid'] : ['prohibited'],
            'device_model_id' => $create ? ['nullable', 'uuid'] : ['prohibited'],
            'description' => ['nullable', 'string', 'max:2000'],
            'rule' => $create ? ['required', 'array'] : ['prohibited'],
            'rule.interval_type' => ['sometimes', 'nullable', Rule::enum(IntervalType::class)],
            'rule.time_value' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'rule.time_unit' => ['nullable', Rule::in(['days', 'months', 'years'])],
            'rule.counter_field_key' => ['nullable', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/'],
            'rule.counter_interval' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'rule.reference' => ['sometimes', Rule::in(['last_done', 'fixed_grid', 'commissioning'])],
            'rule.tolerance_value' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'rule.tolerance_unit' => ['nullable', Rule::in(['days', 'months'])],
            'rule.tolerance_source' => ['nullable', 'string', 'max:255'],
            'rule.warn_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'rule.warn_counter' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'rule.source_kind' => ['sometimes', 'nullable', Rule::in(['manufacturer', 'contract', 'standard', 'internal'])],
            'rule.source_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'rule.country' => ['sometimes', 'string', 'size:2'],
            'rule.notes' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

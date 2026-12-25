<?php

namespace App\Http\Requests\Catalog;

use App\Enums\IntervalType;
use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeadlineRuleVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'interval_type' => ['sometimes', 'nullable', Rule::enum(IntervalType::class)],
            'time_value' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'time_unit' => ['nullable', Rule::in(['days', 'months', 'years'])],
            'counter_field_key' => ['nullable', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/'],
            'counter_interval' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'reference' => ['sometimes', Rule::in(['last_done', 'fixed_grid', 'commissioning'])],
            'tolerance_value' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'tolerance_unit' => ['nullable', Rule::in(['days', 'months'])],
            'tolerance_source' => ['nullable', 'string', 'max:255'],
            'warn_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'warn_counter' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'source_kind' => ['sometimes', 'nullable', Rule::in(['manufacturer', 'contract', 'standard', 'internal'])],
            'source_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'country' => ['sometimes', 'string', 'size:2'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

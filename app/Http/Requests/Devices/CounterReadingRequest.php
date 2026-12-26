<?php

namespace App\Http\Requests\Devices;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CounterReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'counter_key' => ['required', 'string', 'max:60'],
            'value' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'read_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'source' => ['nullable', Rule::in(['manual', 'import', 'device'])],
            'is_correction' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModelRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'device_type_version_id' => ['nullable', 'uuid'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'serial_from' => ['nullable', 'string', 'max:80'],
            'serial_to' => ['nullable', 'string', 'max:80'],
            'scope_note' => ['nullable', 'string', 'max:2000'],
            'technical_data' => ['nullable', 'array'],
            'template_ids' => ['nullable', 'array', 'max:50'],
            'template_ids.*' => ['uuid', 'distinct'],
            'source' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

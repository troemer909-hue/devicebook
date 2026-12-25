<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:160'],
            'category_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FieldGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:160'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

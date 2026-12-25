<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModelVariantRequest extends FormRequest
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
            'article_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

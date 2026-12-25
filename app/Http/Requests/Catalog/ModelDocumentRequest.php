<?php

namespace App\Http\Requests\Catalog;

use App\Enums\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModelDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $create = $this->isMethod('POST');

        return [
            'kind' => [$create ? 'required' : 'sometimes', Rule::in(['manual', 'datasheet', 'service_manual', 'declaration', 'safety', 'other'])],
            'title' => [$create ? 'required' : 'sometimes', 'string', 'max:200'],
            'reference' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', Rule::enum(Locale::class)],
            'version_label' => ['nullable', 'string', 'max:60'],
            'content_language' => ['nullable', Rule::enum(Locale::class)],
        ];
    }
}

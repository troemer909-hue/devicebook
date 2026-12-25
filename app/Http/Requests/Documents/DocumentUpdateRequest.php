<?php

namespace App\Http\Requests\Documents;

use App\Enums\Visibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DocumentUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:200'],
            'document_type' => ['sometimes', Rule::in((array) config('documents.types'))],
            'visibility' => ['sometimes', Rule::enum(Visibility::class)],
        ];
    }
}

<?php

namespace App\Http\Requests\Imports;

use Illuminate\Foundation\Http\FormRequest;

class ImportMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mapping' => ['required_without:template_id', 'array'], 'mapping.*' => ['required', 'string', 'max:255'],
            'template_id' => ['nullable', 'uuid'], 'save_as' => ['nullable', 'string', 'max:120'],
        ];
    }
}

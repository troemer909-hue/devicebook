<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

class ValidateValuesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['values' => ['present', 'array'], 'enforce_required' => ['sometimes', 'boolean']];
    }
}
